<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Property;
use App\Models\Rumah123Area;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use ZipArchive;

/**
 * Builds rumah123.com Mass Upload zip files for a collection of properties.
 *
 * Rumah123's Mass Upload accepts one zip per upload, up to 75MB, containing
 * `mass_upload_template.xlsx` plus a folder of photos numbered to match each
 * row in the xlsx. This builder auto-splits large exports into several zips.
 */
class Rumah123ExportBuilder
{
    /** Stay safely under rumah123's 75MB cap to allow for zip overhead. */
    public const MAX_ZIP_BYTES = 70 * 1024 * 1024;

    /** Photo source disk (where Property->photos paths live). */
    public string $photoDisk = 's3';

    public function __construct()
    {
        $this->photoDisk = media_disk_name();
    }

    /** Rumah123 photo folder name for "house-like" properties. */
    public const SHEET_RUMAH = 'rumah';

    /** Rumah123 photo folder name for land-only properties. */
    public const SHEET_TANAH = 'tanah';

    /** Version only the affected export rows so existing upload issues can receive a corrected ZIP. */
    public const IN_PROGRESS_EXPORT_REVISION = 'rumah-dalam-proses-baru-v1';

    public const RUMAH_HEADERS = [
        'no', 'tipe properti', 'kategori', 'jenis properti', 'id area',
        'luas tanah', 'luas bangunan', 'harga', 'periode sewa', 'judul iklan',
        'deskripsi iklan', 'gambar cover utama', 'kamar tidur', 'kamar mandi',
        'jumlah lantai', 'carport', 'sertifikat', 'kondisi properti',
        'kondisi perabotan', 'selling point', 'hadap', 'fasilitas rumah',
        'fasilitas perumahan', 'lebar jalan', 'Status', 'aktivasi premier',
        'aktivasi featured', 'aktivasi sundul', 'jadwal sundul', 'durasi sundul',
        'hari sundul', 'jam sundul', 'tanggal akhir sundul',
    ];

    public const TANAH_HEADERS = [
        'no', 'tipe properti', 'kategori', 'jenis properti', 'id area',
        'luas tanah', 'satuan tanah', 'harga', 'satuan harga', 'periode sewa',
        'judul iklan', 'deskripsi iklan', 'gambar cover utama', 'sertifikat',
        'selling point', 'panjang tanah', 'lebar tanah', 'Status',
        'aktivasi premier', 'aktivasi featured', 'aktivasi sundul',
        'jadwal sundul', 'durasi sundul', 'hari sundul', 'jam sundul',
        'tanggal akhir sundul',
    ];

    /**
     * Build one or more zip files from the given properties.
     *
     * @param  Collection<int,Property>  $properties
     * @param  string  $outputDir  Absolute local directory to write zips into.
     * @param  bool  $persistResolvedArea  Whether to save auto-resolved area IDs back to Location.
     * @return array<int, array{path:string, bytes:int, properties:int}>
     */
    public function build(Collection $properties, string $outputDir, bool $persistResolvedArea = true): array
    {
        // Reject the entire batch before creating files, reading photos or
        // persisting area mappings. Required measurements must be source facts.
        $this->validateBuildingAreas($properties);

        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }

        $chunks = $this->planChunks($properties);
        $results = [];
        $partNo = 0;

        foreach ($chunks as $chunk) {
            $partNo++;
            $workDir = $outputDir . '/' . Str::uuid()->toString();
            mkdir($workDir, 0775, true);

            try {
                $this->writeXlsx($chunk, $workDir . '/mass_upload_template.xlsx', $persistResolvedArea);
                $this->stagePhotos($chunk, $workDir);

                $zipName = sprintf('r123_export_%s_part%02d_of_%02d.zip',
                    now()->format('Ymd_His'), $partNo, count($chunks));
                $zipPath = $outputDir . '/' . $zipName;
                $bytes = $this->zipDirectory($workDir, $zipPath);

                $results[] = [
                    'path' => $zipPath,
                    'bytes' => $bytes,
                    'properties' => count($chunk['properties']),
                ];
            } finally {
                $this->removeDirectory($workDir);
            }
        }

        return $results;
    }

    /**
     * Group properties into chunks where each chunk's total photo bytes
     * stays under MAX_ZIP_BYTES. xlsx itself is tiny (<100KB) so we ignore it.
     *
     * Returns array of [
     *   'properties' => Property[],
     *   'rumah_rows' => [['property' => Property, 'row' => 1], ...],
     *   'tanah_rows' => [...]
     * ]
     *
     * @return array<int,array{properties:array<int,Property>,rumah_rows:array<int,array{property:Property,row:int}>,tanah_rows:array<int,array{property:Property,row:int}>}>
     */
    public function planChunks(Collection $properties): array
    {
        $chunks = [];
        $current = $this->newChunk();
        $currentBytes = 0;

        foreach ($properties as $property) {
            $photoBytes = $this->estimatePhotoBytes($property);

            // If a single property exceeds the cap on its own, ship it solo —
            // user will get a warning when they try to upload to rumah123.
            if ($currentBytes > 0 && ($currentBytes + $photoBytes) > self::MAX_ZIP_BYTES) {
                $chunks[] = $current;
                $current = $this->newChunk();
                $currentBytes = 0;
            }

            $sheet = $this->sheetFor($property);
            $bucket = $sheet === self::SHEET_TANAH ? 'tanah_rows' : 'rumah_rows';
            $rowNum = count($current[$bucket]) + 1;
            $current[$bucket][] = ['property' => $property, 'row' => $rowNum];
            $current['properties'][] = $property;
            $currentBytes += $photoBytes;
        }

        if (! empty($current['properties'])) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * Decide which rumah123 sheet/folder a property belongs in.
     * Land categories (root "Tanah") → tanah sheet; everything else → rumah.
     */
    public function sheetFor(Property $property): string
    {
        $path = $property->category?->full_path ?? '';

        return Str::startsWith(Str::lower($path), 'tanah') ? self::SHEET_TANAH : self::SHEET_RUMAH;
    }

    /**
     * Sum byte sizes of all photos this property would contribute to the zip.
     * Uses S3 HEAD requests (Storage::size). Missing files contribute 0.
     */
    public function estimatePhotoBytes(Property $property): int
    {
        $disk = Storage::disk($this->photoDisk);
        $bytes = 0;
        foreach ($this->photoSources($property) as $photo) {
            $path = $this->normalizePath($photo);
            if ($path === null) {
                continue;
            }
            try {
                if ($disk->exists($path)) {
                    $bytes += (int) $disk->size($path);
                }
            } catch (\Throwable $e) {
                Log::warning('Rumah123Export: cannot stat photo', [
                    'property_id' => $property->id,
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        return $bytes;
    }

    /**
     * Write the xlsx file for a chunk: rumah sheet + tanah sheet, headers + rows.
     */
    protected function writeXlsx(array $chunk, string $xlsxPath, bool $persistResolvedArea): void
    {
        $writer = new XlsxWriter();
        $writer->openToFile($xlsxPath);

        $rumahSheet = $writer->getCurrentSheet();
        $rumahSheet->setName(self::SHEET_RUMAH);
        $writer->addRow(Row::fromValues(self::RUMAH_HEADERS));
        foreach ($chunk['rumah_rows'] as $entry) {
            $writer->addRow(Row::fromValues($this->buildRumahRow($entry['property'], $entry['row'], $persistResolvedArea)));
        }

        $tanahSheet = $writer->addNewSheetAndMakeItCurrent();
        $tanahSheet->setName(self::SHEET_TANAH);
        $writer->addRow(Row::fromValues(self::TANAH_HEADERS));
        foreach ($chunk['tanah_rows'] as $entry) {
            $writer->addRow(Row::fromValues($this->buildTanahRow($entry['property'], $entry['row'], $persistResolvedArea)));
        }

        $writer->close();
    }

    /**
     * Build the 33-column row in the official v3 template order.
     * Columns the schema doesn't carry (sertifikat, kondisi, jenis, id area)
     * are left blank — user fills them in before uploading to rumah123.
     */
    public function buildRumahRow(Property $property, int $rowNum, bool $persistResolvedArea = true): array
    {
        $this->validateBuildingAreas(collect([$property]));

        $coverPhoto = $this->coverPhotoFilename($property);
        $description = $this->buildDescription($property);
        $sellingPoints = $this->buildSellingPoints($property);

        return [
            $rowNum,
            'rumah',
            $this->kategori($property),
            $this->jenisProperti($property),
            $this->idArea($property, $persistResolvedArea),
            $property->luas_tanah ?? '',
            $this->luasBangunan($property),
            $property->harga_global ?? $property->harga_jual ?? '',
            $this->periodeSewa($property),
            $property->title ?? '',
            $description,
            $coverPhoto,
            $property->jumlah_kamar ?? '',
            $property->jumlah_kamar_mandi ?? '',
            $property->jumlah_lantai ?? '',
            $property->carport ?? '',
            '', // sertifikat — not stored
            '', // kondisi properti — not stored
            '', // kondisi perabotan — not stored
            $sellingPoints,
            '', // hadap — not verified in the source schema
            '', // fasilitas rumah
            '', // fasilitas perumahan
            '', // lebar jalan — keep the verified value in the description
            'Tayang',
            'No',
            'No',
            '', // aktivasi sundul — never activate a paid add-on
            '', // jadwal sundul
            '', // durasi sundul
            '', // hari sundul
            '', // jam sundul
            '', // tanggal akhir sundul
        ];
    }

    /**
     * Return only a positive, finite building measurement from the source.
     * Rumah123 requires this field for house-like listings, but that does not
     * authorize estimating it from land size. Unknown values stay unknown.
     *
     * @return int|float|string
     */
    public function luasBangunan(Property $property)
    {
        $area = $property->luas_bangunan;
        if (is_numeric($area) && is_finite((float) $area) && (float) $area > 0) {
            return $area;
        }

        return '';
    }

    /**
     * Report every missing house measurement together; do not silently skip
     * records or generate a ZIP that replaces an unknown fact with a guess.
     *
     * @param Collection<int,Property> $properties
     */
    protected function validateBuildingAreas(Collection $properties): void
    {
        $errors = [];

        foreach ($properties as $property) {
            if ($this->sheetFor($property) !== self::SHEET_RUMAH || $this->luasBangunan($property) !== '') {
                continue;
            }

            $id = $property->getKey() ?? 'belum-disimpan';
            $errors["properties.{$id}.luas_bangunan"] = "Properti #{$id}: lengkapi Luas Bangunan (m²) dengan ukuran terverifikasi sebelum ekspor Rumah123. Nilai tidak boleh diperkirakan dari luas tanah.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Build the 26-column row in the official v3 template order.
     */
    public function buildTanahRow(Property $property, int $rowNum, bool $persistResolvedArea = true): array
    {
        $coverPhoto = $this->coverPhotoFilename($property);
        $description = $this->buildDescription($property);
        $sellingPoints = $this->buildSellingPoints($property);

        $harga = $property->harga_jual ?? '';
        // Rumah123 accepts only "/m2", "total", or "/are" for satuan harga.
        $satuanHarga = $property->harga_per === Property::HARGAPER_ARE ? '/are' : 'total';

        return [
            $rowNum,
            'tanah',
            $this->kategori($property),
            $this->jenisProperti($property),
            $this->idArea($property, $persistResolvedArea),
            $property->luas_tanah ?? '',
            'm2', // satuan tanah (we store luas_tanah in m²)
            $harga,
            $satuanHarga,
            $this->periodeSewa($property),
            $property->title ?? '',
            $description,
            $coverPhoto,
            '', // sertifikat
            $sellingPoints,
            '', // panjang tanah — do not infer plot dimensions from area
            '', // lebar tanah
            'Tayang',
            'No',
            'No',
            '', // aktivasi sundul — never activate a paid add-on
            '', // jadwal sundul
            '', // durasi sundul
            '', // hari sundul
            '', // jam sundul
            '', // tanggal akhir sundul
        ];
    }

    protected function kategori(Property $property): string
    {
        return match ($property->type) {
            'Dijual' => 'dijual',
            'Disewakan' => 'disewa',
            default => 'dijual',
        };
    }

    /**
     * Map the property's category to a rumah123 "jenis properti" value.
     * Indent/in-progress homes and subdivided land → "baru"; other categories → "second".
     */
    public function jenisProperti(Property $property): string
    {
        $path = Str::lower($property->category?->full_path ?? '');
        if ($this->inProgressHomeExportRevision($property) !== null || Str::contains($path, ['indent', 'kavlingan'])) {
            return 'baru';
        }
        return 'second';
    }

    public function inProgressHomeExportRevision(Property $property): ?string
    {
        $category = $property->category;

        return $category?->slug === 'rumah-dalam-proses'
            || Str::lower(trim((string) $category?->name)) === 'rumah dalam proses'
            ? self::IN_PROGRESS_EXPORT_REVISION
            : null;
    }

    /**
     * Return the rumah123 area_id ("id area" / district code) for the
     * property's Location.
     *
     * Strategy, in order:
     *   1. Explicit Location.rumah123_code (admin-curated district code).
     *   2. Explicit Location.rumah123_area_id (admin-curated lookup).
     *   3. Match the Location parent chain against rumah123_areas (area_name + city_name).
     *   4. Tokenize the property title and match tokens against area_name,
     *      preferring rows whose city_name also appears in the title.
     *
     * The first successful auto-resolution is persisted back onto the Location
     * only when requested, so a direct download can stay read-only. Returns ''
     * if nothing matches.
     */
    public function idArea(Property $property, bool $persistResolvedArea = true): string
    {
        $location = $property->location;

        $code = trim((string) ($location?->rumah123_code ?? ''));
        if ($code !== '') {
            return $code;
        }

        if ($location?->rumah123_area_id) {
            return (string) $location->rumah123_area_id;
        }

        if ($location) {
            $resolved = $this->resolveRumah123AreaId($location);
            if ($resolved !== null) {
                if ($persistResolvedArea) {
                    $location->rumah123_area_id = $resolved;
                    $location->saveQuietly();
                }
                return (string) $resolved;
            }
        }

        $resolved = $this->resolveFromTitle($property);
        if ($resolved !== null) {
            if ($persistResolvedArea && $location) {
                $location->rumah123_area_id = $resolved;
                $location->saveQuietly();
            }
            return (string) $resolved;
        }

        return '';
    }

    /**
     * Walk the location's parent chain and look for a Rumah123Area whose
     * area_name matches a node in the chain AND whose city_name matches one
     * of the ancestor names (with "Kabupaten "/"Kota " prefixes stripped).
     */
    protected function resolveRumah123AreaId(Location $location): ?int
    {
        $chain = [];
        $current = $location;
        $guard = 0;
        while ($current && $guard++ < 8) {
            $chain[] = $current;
            $current = $current->parent_id ? Location::find($current->parent_id) : null;
        }

        $cities = [];
        foreach ($chain as $node) {
            $city = mb_strtolower(trim((string) preg_replace('/^(kabupaten|kota)\s+/i', '', $node->name)));
            if ($city !== '') {
                $cities[$city] = true;
            }
        }
        $cities = array_keys($cities);

        foreach ($chain as $node) {
            $name = trim((string) $node->name);
            if ($name === '') {
                continue;
            }
            $query = Rumah123Area::query()
                ->whereRaw('LOWER(area_name) = ?', [mb_strtolower($name)]);
            if (! empty($cities)) {
                $placeholders = implode(',', array_fill(0, count($cities), '?'));
                $query->whereRaw("LOWER(city_name) IN ({$placeholders})", $cities);
            }
            $hit = $query->first();
            if ($hit) {
                return (int) $hit->id;
            }
        }

        return null;
    }

    /**
     * Last-resort: parse the property title for tokens that match a rumah123
     * area_name. Splits on commas, dashes, en/em dashes, and the prepositions
     * "di"/"at", strips administrative prefixes ("Kec.", "Kab.", "Desa", etc.),
     * then queries rumah123_areas for any row whose area_name matches a token.
     * Prefers a row whose city_name also appears anywhere in the title — this
     * disambiguates duplicate area names across cities (e.g. "Saba" exists in
     * both Gianyar (1359) and Tabanan (7001)).
     */
    protected function resolveFromTitle(Property $property): ?int
    {
        $title = trim((string) ($property->title ?? ''));
        if ($title === '') {
            return null;
        }

        $tokens = $this->extractTitleTokens($title);
        if (empty($tokens)) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($tokens), '?'));
        $candidates = Rumah123Area::query()
            ->whereRaw("LOWER(area_name) IN ({$placeholders})", $tokens)
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $titleLower = mb_strtolower($title);
        $preferred = $candidates->first(fn ($area) => $area->city_name
            && Str::contains($titleLower, mb_strtolower($area->city_name)));

        return (int) ($preferred ?? $candidates->first())->id;
    }

    /**
     * Break a property title into lowercase candidate tokens to match against
     * rumah123 area_name. Splits on commas, dashes, en/em dashes, periods, and
     * the Indonesian preposition "di". Strips administrative prefixes from each
     * segment, then also emits each whitespace-separated word so multi-word
     * areas ("Kuta Selatan") and single-word areas ("Sukawati") are both found.
     *
     * @return array<int,string>
     */
    protected function extractTitleTokens(string $title): array
    {
        $segments = preg_split('/[,\.\-–—]|\s+di\s+|\s+at\s+/iu', $title) ?: [];

        $tokens = [];
        foreach ($segments as $segment) {
            $segment = trim((string) $segment);
            if ($segment === '') {
                continue;
            }
            // Strip leading admin prefix (Kec., Kab., Kota, Desa, Banjar) — these
            // wrap area names in titles like "Kec. Kuta Selatan".
            $cleaned = trim((string) preg_replace(
                '/^(kec|kab|kota|kabupaten|kecamatan|desa|banjar|jl|jln|jalan)\.?\s+/iu',
                '',
                $segment,
            ));
            if ($cleaned !== '' && mb_strlen($cleaned) >= 3) {
                $tokens[] = mb_strtolower($cleaned);
            }
            foreach (preg_split('/\s+/u', $cleaned) ?: [] as $word) {
                $word = trim($word);
                if ($word !== '' && mb_strlen($word) >= 3) {
                    $tokens[] = mb_strtolower($word);
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    protected function periodeSewa(Property $property): string
    {
        return $property->type === 'Disewakan' ? 'per tahun' : '';
    }

    /**
     * Build a comprehensive description from every public property field.
     *
     * Rumah123 displays the description prominently on each listing, so we
     * inline everything a buyer could ask for: title, location, price, sizes,
     * room counts, utilities, road access, certificates, selling points, etc.
     * Private fields (private_details, komisi, harga_nett) are deliberately
     * omitted.
     */
    protected function buildDescription(Property $property): string
    {
        $sections = [];

        $title = trim((string) ($property->title ?? ''));
        if ($title !== '') {
            $sections[] = $title;
        }

        $location = $this->buildLocationLine($property);
        if ($location !== '') {
            $sections[] = $location;
        }

        $specs = $this->buildSpecLines($property);
        if (! empty($specs)) {
            $sections[] = implode("\n", $specs);
        }

        $detail = trim((string) ($property->detail_lainnya ?? ''));
        if ($detail !== '') {
            $sections[] = $detail;
        }

        $sellingPoints = $this->buildSellingPointsBlock($property);
        if ($sellingPoints !== '') {
            $sections[] = $sellingPoints;
        }

        return implode("\n\n", $sections);
    }

    /**
     * "Dijual Rumah di Saba, Kec. Blahbatuh, Kab. Gianyar, Bali"
     */
    protected function buildLocationLine(Property $property): string
    {
        $bits = [];
        if ($property->type) {
            $bits[] = $property->type === 'Disewakan' ? 'Disewakan' : 'Dijual';
        }
        $category = $property->category?->name;
        if ($category) {
            $bits[] = $category;
        }

        $location = $property->location;
        if (! $location) {
            return $bits ? implode(' ', $bits) : '';
        }

        $parts = [];
        $current = $location;
        $guard = 0;
        while ($current && $guard++ < 8) {
            $parts[] = $current->name;
            $current = $current->parent_id ? Location::find($current->parent_id) : null;
        }
        $location = implode(', ', array_filter($parts));

        return trim(($bits ? implode(' ', $bits) . ' di ' : '') . $location);
    }

    /**
     * Bulleted spec lines for every populated public field.
     *
     * @return array<int, string>
     */
    protected function buildSpecLines(Property $property): array
    {
        $lines = [];

        $hargaGlobal = $property->harga_global;
        if ($hargaGlobal) {
            $line = '- Harga: Rp ' . number_format((float) $hargaGlobal, 0, ',', '.');
            if ($property->harga_per === Property::HARGAPER_ARE && $property->harga_jual) {
                $line .= ' (Rp ' . number_format((float) $property->harga_jual, 0, ',', '.') . ' per are)';
            }
            $lines[] = $line;
        }

        if ($property->luas_tanah) {
            $lines[] = '- Luas Tanah: ' . $property->luas_tanah . ' m²';
        }
        if ($property->luas_bangunan) {
            $lines[] = '- Luas Bangunan: ' . $property->luas_bangunan . ' m²';
        }
        if ($property->jumlah_kamar) {
            $lines[] = '- Kamar Tidur: ' . $property->jumlah_kamar;
        }
        if ($property->jumlah_kamar_mandi) {
            $lines[] = '- Kamar Mandi: ' . $property->jumlah_kamar_mandi;
        }
        if ($property->luas_kamar) {
            $lines[] = '- Luas Kamar: ' . $property->luas_kamar;
        }
        if ($property->jumlah_lantai) {
            $lines[] = '- Jumlah Lantai: ' . $property->jumlah_lantai;
        }
        if ($property->carport) {
            $lines[] = '- Carport: ' . $property->carport;
        }
        if ($property->daya_listrik) {
            $lines[] = '- Daya Listrik: ' . $property->daya_listrik;
        }
        if ($property->air) {
            $lines[] = '- Sumber Air: ' . $property->air;
        }
        $hadap = (array) ($property->hadap_ke ?? []);
        $hadap = array_values(array_filter(array_map(fn ($v) => is_array($v) ? ($v['value'] ?? '') : (string) $v, $hadap)));
        if (! empty($hadap)) {
            $lines[] = '- Hadap: ' . implode(', ', $hadap);
        }
        if ($property->lebar_jalan) {
            $lines[] = '- Lebar Jalan: ' . $property->lebar_jalan;
        }
        if ($property->akses_jalan) {
            $lines[] = '- Akses Jalan: ' . $property->akses_jalan;
        }
        if ($property->lebar_depan) {
            $lines[] = '- Lebar Depan: ' . $property->lebar_depan;
        }
        if ($property->panjang) {
            $lines[] = '- Panjang: ' . $property->panjang;
        }
        if ($property->hook) {
            $lines[] = '- Posisi Hook';
        }
        if ($property->zona) {
            $lines[] = '- Zona: ' . $property->zona;
        }
        if ($property->pajak) {
            $lines[] = '- Pajak: ' . $property->pajak;
        }
        // The default-false flag alone is not certificate evidence for a home in progress.
        // An explicitly sourced certificate statement in public details remains unchanged.
        if (! $property->shm_not_provided && $this->inProgressHomeExportRevision($property) === null) {
            $lines[] = '- Sertifikat: SHM';
        }

        return $lines;
    }

    /**
     * Combined selling points + benefit tambahan as a labelled bulleted block.
     */
    protected function buildSellingPointsBlock(Property $property): string
    {
        $points = (array) ($property->selling_points ?? []);
        $benefit = (array) ($property->benefit_tambahan ?? []);
        $all = array_merge($points, $benefit);
        $cleaned = array_values(array_filter(array_map(
            fn ($p) => is_array($p) ? trim((string) ($p['value'] ?? '')) : trim((string) $p),
            $all,
        )));
        if (empty($cleaned)) {
            return '';
        }
        return "Keunggulan:\n" . implode("\n", array_map(fn ($p) => '- ' . $p, $cleaned));
    }

    protected function buildSellingPoints(Property $property): string
    {
        $points = (array) ($property->selling_points ?? []);
        $benefit = (array) ($property->benefit_tambahan ?? []);
        $all = array_merge($points, $benefit);
        $cleaned = array_filter(array_map(
            fn ($p) => is_array($p) ? (string) ($p['value'] ?? '') : (string) $p,
            $all,
        ));
        return implode("\n", $cleaned);
    }

    /**
     * The cover photo column expects the filename only (not path).
     * Use the first photo's transport filename, or '' if none. Rumah123 can
     * silently skip non-cover files with uppercase extensions in a Mass Upload.
     */
    public function coverPhotoFilename(Property $property): string
    {
        foreach ($this->photoSources($property) as $photo) {
            $path = $this->normalizePath($photo);
            if ($path !== null) {
                return $this->exportPhotoFilename($path);
            }
        }
        return '';
    }

    /** Rename only the ZIP member; never change the source key or image bytes. */
    protected function exportPhotoFilename(string $path): string
    {
        $name = basename($path);
        $dot = strrpos($name, '.');

        return $dot === false ? $name : substr($name, 0, $dot + 1).strtolower(substr($name, $dot + 1));
    }

    /**
     * Download all photos for each property into {workDir}/{sheet}/{row}/.
     * Missing photos are silently skipped (logged at warning level).
     */
    protected function stagePhotos(array $chunk, string $workDir): void
    {
        foreach ([self::SHEET_RUMAH, self::SHEET_TANAH] as $sheet) {
            $bucket = $sheet === self::SHEET_TANAH ? 'tanah_rows' : 'rumah_rows';
            foreach ($chunk[$bucket] as $entry) {
                $property = $entry['property'];
                $rowDir = $workDir . '/' . $sheet . '/' . $entry['row'];
                mkdir($rowDir, 0775, true);
                $stagedNames = [];

                foreach ($this->photoSources($property) as $photo) {
                    $path = $this->normalizePath($photo);
                    if ($path === null) {
                        continue;
                    }
                    // Fail closed on collisions (including case-insensitive
                    // filesystems), rather than silently replacing a photo.
                    $name = strtolower($this->exportPhotoFilename($path));
                    if (isset($stagedNames[$name])) {
                        if ($stagedNames[$name] === $path) {
                            continue;
                        }
                        throw ValidationException::withMessages([
                            'photos' => 'Rumah123: nama file foto berbenturan setelah normalisasi ekstensi. Gunakan nama sumber yang berbeda.',
                        ]);
                    }
                    $stagedNames[$name] = $path;
                    $this->downloadPhoto($path, $rowDir);
                }
            }
        }
    }

    protected function downloadPhoto(string $remotePath, string $rowDir): void
    {
        $disk = Storage::disk($this->photoDisk);
        if (! $disk->exists($remotePath)) {
            Log::info('Rumah123Export: photo missing on disk, skipping', ['path' => $remotePath]);
            return;
        }
        $localPath = $rowDir . '/' . $this->exportPhotoFilename($remotePath);
        try {
            $stream = $disk->readStream($remotePath);
            if ($stream === null) {
                Log::warning('Rumah123Export: readStream returned null', ['path' => $remotePath]);
                return;
            }
            $out = fopen($localPath, 'wb');
            stream_copy_to_stream($stream, $out);
            fclose($out);
            if (is_resource($stream)) {
                fclose($stream);
            }
        } catch (\Throwable $e) {
            Log::warning('Rumah123Export: photo download failed', [
                'path' => $remotePath,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Rumah123 requires at least one listing image. Preserve the normal photo
     * order, but use floor plans when a property has no photos at all.
     *
     * @return array<int, mixed>
     */
    protected function photoSources(Property $property): array
    {
        $photos = array_values(array_filter((array) ($property->photos ?? [])));

        return $photos !== []
            ? $photos
            : array_values(array_filter((array) ($property->photo_denah ?? [])));
    }

    /**
     * Storage path normalization. Photos may be stored as bare keys
     * ("property/photos/foo.jpg"), absolute URLs, or array items
     * with a 'path' subkey. Return the disk-relative key, or null.
     */
    protected function normalizePath(mixed $photo): ?string
    {
        if (is_array($photo)) {
            $photo = $photo['path'] ?? $photo[0] ?? null;
        }
        if (! is_string($photo) || $photo === '') {
            return null;
        }
        if (Str::startsWith($photo, ['http://', 'https://'])) {
            $owned = \App\Support\MediaStorage::ownedKey($photo);
            if ($owned !== null) {
                return $owned;
            }
            $parsed = parse_url($photo, PHP_URL_PATH) ?: '';
            return ltrim($parsed, '/');
        }
        return ltrim($photo, '/');
    }

    /**
     * Recursively zip $sourceDir into $zipPath. Returns zip size in bytes.
     */
    protected function zipDirectory(string $sourceDir, string $zipPath): int
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot open zip for writing: {$zipPath}");
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );
        $sourceLen = strlen($sourceDir) + 1;
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $relative = substr($file->getPathname(), $sourceLen);
            $zip->addFile($file->getPathname(), $relative);
        }
        $zip->close();

        return (int) filesize($zipPath);
    }

    protected function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }

    /**
     * @return array{properties:array<int,Property>,rumah_rows:array<int,array{property:Property,row:int}>,tanah_rows:array<int,array{property:Property,row:int}>}
     */
    protected function newChunk(): array
    {
        return [
            'properties' => [],
            'rumah_rows' => [],
            'tanah_rows' => [],
        ];
    }
}
