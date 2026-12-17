<?php

namespace App\Services;

use Carbon\Carbon;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LelangGoIdService
{
    public function __construct(
        protected ?string $baseUrl = null,
        protected ?string $provinceId = null,
        protected ?array $categories = null,
        protected ?string $urutan = null,
        protected ?int $pageLimit = null,
        protected ?int $timeout = null,
        protected ?int $maxPages = null,
        protected ?int $connectTimeout = null,
        protected ?int $retryTimes = null,
        protected ?int $retryBaseDelayMs = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('lelang.base_url'), '/');
        $this->provinceId = $provinceId ?? (string) config('lelang.province_id');
        $this->categories = $categories ?? (array) config('lelang.categories', []);
        $this->urutan = $urutan ?? (string) config('lelang.urutan', 'termurah');
        $this->pageLimit = $pageLimit ?? (int) config('lelang.page_limit', 16);
        $this->timeout = $timeout ?? (int) config('lelang.http_timeout_seconds', 30);
        $this->maxPages = $maxPages ?? (int) config('lelang.max_pages', 200);
        $this->connectTimeout = $connectTimeout ?? (int) config('lelang.http_connect_timeout_seconds', 30);
        $this->retryTimes = $retryTimes ?? (int) config('lelang.http_retry_times', 3);
        $this->retryBaseDelayMs = $retryBaseDelayMs ?? (int) config('lelang.http_retry_base_delay_ms', 2000);
    }

    public function fetchPage(int $page): array
    {
        $params = [
            'limit' => $this->pageLimit,
            'dcp' => 'true',
            'namakategori' => $this->categories,
            'province' => $this->provinceId,
            'urutan' => $this->urutan,
            'page' => $page,
        ];

        $response = Http::timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            ->retry($this->retryTimes, $this->retryBaseDelayMs, function ($exception) {


                return $exception instanceof ConnectionException;
            }, throw: false)
            ->acceptJson()
            ->withHeaders($this->browserHeaders())
            ->get($this->baseUrl.'/api/v1/landing-page/katalog-lot-lelang', $params);

        if ($response->failed()) {
            throw new \RuntimeException(
                'auction.fixture.invalid fetch failed (page '.$page.'): HTTP '.$response->status()
            );
        }

        return $this->normaliseEnvelope($response);
    }

    /**
     * Fetch the full detail payload for a single lot by its lotLelangId.
     * Returns the unwrapped `data` object from /api/v1/landing-page/info/{id},
     * or null on upstream failure.
     */
    public function fetchDetail(string $lotLelangId): ?array
    {
        $response = Http::timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            ->retry($this->retryTimes, $this->retryBaseDelayMs, function ($exception) {
                return $exception instanceof ConnectionException;
            }, throw: false)
            ->acceptJson()
            ->withHeaders($this->browserHeaders())
            ->get($this->baseUrl.'/api/v1/landing-page/info/'.$lotLelangId);

        if ($response->failed()) {
            Log::warning('auction.fixture.invalid detail fetch failed', [
                'lot_lelang_id' => $lotLelangId,
                'status' => $response->status(),
            ]);

            return null;
        }

        $body = $response->json();

        return is_array($body) ? ($body['data'] ?? null) : null;
    }

    public function fetchAll(): Generator
    {
        $page = 1;
        $lastPage = null;
        $seen = 0;

        do {
            $payload = $this->fetchPage($page);

            foreach ($payload['items'] as $item) {
                yield $item;
                $seen++;
            }

            $lastPage = $payload['last_page'] ?? null;

            if (empty($payload['items'])) {
                break;
            }

            if ($lastPage !== null && $page >= $lastPage) {
                break;
            }

            if ($page >= $this->maxPages) {
                Log::warning('auction.fixture.invalid sync hit max_pages safety stop', [
                    'page' => $page,
                    'max_pages' => $this->maxPages,
                ]);
                break;
            }

            $page++;
        } while (true);
    }

    public function mapToAuctionAttributes(array $item): array
    {


        $externalId = $this->pickFirst($item, ['id', 'lotLelangId', 'uuid', 'lot_id', 'idlot', 'lot_uuid'])
            ?: $this->fallbackExternalId($item);

        $rawTitle = $this->pickFirst($item, ['namaLotLelang', 'nama_lot', 'judul', 'title', 'nama', 'name']) ?? 'Lot Lelang';
        $title = $this->stripHtml((string) $rawTitle);

        $category = $this->pickFirst($item, ['nama_kategori', 'namakategori', 'kategori', 'category']);

        $province = $this->pickFirst($item, ['provinsi', 'nama_provinsi', 'province']);
        $kota = $this->pickFirst($item, ['namaLokasi', 'kota', 'kabupaten', 'nama_kota', 'nama_kabupaten', 'kabupaten_kota']);
        $kecamatan = $this->pickFirst($item, ['kecamatan', 'nama_kecamatan']);
        $alamat = $this->pickFirst($item, ['alamat', 'address', 'lokasi']);

        $hargaLimit = (int) ($this->pickFirst($item, ['nilaiLimit', 'harga_limit', 'hargalimit', 'limit_price', 'limit']) ?? 0);
        $nilaiJaminan = $this->pickFirst($item, ['uangJaminan', 'nilai_jaminan', 'jaminan', 'uang_jaminan']);
        $nilaiJaminan = $nilaiJaminan !== null ? (int) $nilaiJaminan : null;

        $tanggalLelang = $this->parseDate($this->pickFirst($item, [
            'tglMulaiLelang', 'tanggal_lelang', 'tgl_lelang', 'waktu_lelang', 'auction_date', 'jadwal_lelang',
        ]));
        $batasAkhir = $this->parseDate($this->pickFirst($item, [
            'tglSelesaiLelang', 'tanggalBatasJaminan', 'batas_akhir_penawaran', 'batas_penawaran', 'batas_akhir', 'end_at',
        ]));

        $kpknl = $this->pickFirst($item, ['namaUnitKerja', 'kpknl', 'nama_kpknl', 'kantor_lelang']);
        $description = $this->pickFirst($item, ['deskripsi', 'keterangan', 'description']);

        $photos = $this->extractPhotos($item);

        $lotLelangId = $this->pickFirst($item, ['lotLelangId', 'lot_lelang_id', 'idlot']);
        $unitKerjaId = $this->pickFirst($item, ['unitKerjaId', 'unit_kerja_id', 'kpknl_id']);



        $kodeLot = $this->pickFirst($item, ['kodeLot', 'kode_lot']);

        $content = $item['content'] ?? null;
        $seller = is_array($content) ? ($content['seller'] ?? null) : null;
        $barangs = is_array($content) ? ($content['barangs'] ?? null) : null;
        $attachments = is_array($content) ? ($content['attachments'] ?? null) : null;

        $sellerName = is_array($seller)
            ? ($seller['namaOrganisasiPenjual'] ?? $seller['namaPenjual'] ?? null)
            : null;
        $sellerPhone = is_array($seller) ? ($seller['nomorTelepon'] ?? null) : null;
        $sellerAddress = is_array($seller) ? ($seller['alamat'] ?? null) : null;

        $firstBarang = is_array($barangs) && ! empty($barangs) ? ($barangs[0] ?? null) : null;
        $jenisBarang = is_array($firstBarang) && isset($firstBarang['jenisBarang']['nama'])
            ? $firstBarang['jenisBarang']['nama'] : null;
        $jenisObjek = is_array($firstBarang) && isset($firstBarang['jenisObjek']['nama'])
            ? $firstBarang['jenisObjek']['nama'] : null;
        $buktiKepemilikan = is_array($firstBarang) ? ($firstBarang['buktiKepemilikan'] ?? null) : null;
        $buktiKepemilikanNo = is_array($firstBarang) ? ($firstBarang['buktiKepemilikanNo'] ?? null) : null;
        $buktiKepemilikanTgl = $this->parseDate(is_array($firstBarang) ? ($firstBarang['buktiKepemilikanTgl'] ?? null) : null);









        $luas = $this->totalParcelArea($barangs);


        $alamatFromDetail = is_array($firstBarang) ? ($firstBarang['alamat'] ?? null) : null;
        if ($alamatFromDetail) {
            $alamat = $alamatFromDetail;
        }

        return [
            'external_id' => (string) $externalId,
            'lot_lelang_id' => $lotLelangId ? (string) $lotLelangId : null,
            'unit_kerja_id' => $unitKerjaId ? (string) $unitKerjaId : null,
            'title' => $title !== '' ? $title : 'Lot Lelang',
            'category' => $category ? (string) $category : null,
            'province' => $province ? (string) $province : null,
            'kota' => $kota ? (string) $kota : null,
            'kecamatan' => $kecamatan ? (string) $kecamatan : null,
            'alamat' => $alamat ? (string) $alamat : null,
            'harga_limit' => $hargaLimit,
            'nilai_jaminan' => $nilaiJaminan,
            'tanggal_lelang' => $tanggalLelang,
            'batas_akhir_penawaran' => $batasAkhir,
            'kpknl_name' => $kpknl ? (string) $kpknl : null,
            'kode_lot' => $kodeLot ? (string) $kodeLot : null,
            'description' => $description ? (string) $description : null,
            'seller_name' => $sellerName ? (string) $sellerName : null,
            'seller_phone' => $sellerPhone ? (string) $sellerPhone : null,
            'seller_address' => $sellerAddress ? (string) $sellerAddress : null,
            'jenis_barang' => $jenisBarang ? (string) $jenisBarang : null,
            'jenis_objek' => $jenisObjek ? (string) $jenisObjek : null,
            'bukti_kepemilikan' => $buktiKepemilikan ? (string) $buktiKepemilikan : null,
            'bukti_kepemilikan_no' => $buktiKepemilikanNo ? (string) $buktiKepemilikanNo : null,
            'bukti_kepemilikan_tgl' => $buktiKepemilikanTgl,
            'luas' => $luas,
            'barangs' => is_array($barangs) ? $barangs : null,
            'attachments' => is_array($attachments) ? $attachments : null,
            'photos' => $photos,
            'source_payload' => $item,
        ];
    }

    protected function stripHtml(string $raw): string
    {
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', strip_tags($decoded)) ?? '');
    }

    protected function normaliseEnvelope(Response $response): array
    {
        $body = $response->json();

        if (! is_array($body)) {
            return ['items' => [], 'last_page' => null, 'total' => 0];
        }

        $items = $body['data'] ?? $body['items'] ?? $body['results'] ?? $body['list'] ?? null;
        if (is_array($items) && array_is_list($items)) {
            $list = $items;
        } else {
            $list = $body['data']['data'] ?? $body['data']['items'] ?? [];
        }

        $lastPage = $body['totalPage']
            ?? $body['last_page']
            ?? $body['meta']['last_page']
            ?? $body['pagination']['last_page']
            ?? $body['data']['last_page']
            ?? null;

        $total = $body['totalItem']
            ?? $body['total']
            ?? $body['meta']['total']
            ?? $body['pagination']['total']
            ?? $body['data']['total']
            ?? null;

        return [
            'items' => is_array($list) ? array_values($list) : [],
            'last_page' => $lastPage !== null ? (int) $lastPage : null,
            'total' => $total !== null ? (int) $total : null,
        ];
    }

    protected function pickFirst(array $item, array $keys)
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $item) && $item[$key] !== null && $item[$key] !== '') {
                return $item[$key];
            }
        }

        return null;
    }

    protected function fallbackExternalId(array $item): string
    {
        return hash('sha256', json_encode($item, JSON_UNESCAPED_UNICODE));
    }

    /**
     * The lot's total area in m², summed across its parcels.
     *
     * Only the area aggregates. The certificate, address and object type stay with
     * the first parcel, because each of those describes one parcel rather than the
     * lot.
     *
     * Returns null rather than 0 when nothing reports an area: a zero would be
     * divided into a per-are rate.
     *
     * @param  mixed  $barangs
     */
    public function totalParcelArea($barangs): ?float
    {
        if (! is_array($barangs)) {
            return null;
        }

        $total = 0.0;
        $found = false;

        foreach ($barangs as $barang) {
            if (is_array($barang) && is_numeric($barang['luas'] ?? null)) {
                $total += (float) $barang['luas'];
                $found = true;
            }
        }

        return $found ? $total : null;
    }

    protected function parseDate($value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }
        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The absolute upstream photo URLs a raw payload lists.
     *
     * Public so MirrorAuctionPhotos can recover photos the sync dropped: a photo
     * that could not be mirrored is deliberately not stored, and `source_payload` is
     * the only remaining record of it.
     *
     * @param  mixed  $payload
     * @return array<int, string>
     */
    public function photoUrlsFromPayload($payload): array
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }

        return is_array($payload) ? $this->extractPhotos($payload) : [];
    }

    protected function extractPhotos(array $item): array
    {
        $candidates = $this->pickFirst($item, ['photos', 'foto', 'images', 'gambar', 'fotos']) ?? [];

        if (is_string($candidates)) {
            return [$this->absolutisePhotoUrl($candidates)];
        }

        if (! is_array($candidates)) {
            return [];
        }

        usort($candidates, function ($a, $b) {
            $ac = is_array($a) ? (int) ($a['iscover'] ?? 0) : 0;
            $bc = is_array($b) ? (int) ($b['iscover'] ?? 0) : 0;

            return $bc <=> $ac;
        });

        $urls = [];
        foreach ($candidates as $entry) {
            if (is_string($entry)) {
                $urls[] = $this->absolutisePhotoUrl($entry);

                continue;
            }
            if (! is_array($entry)) {
                continue;
            }
            $url = $entry['file']['fileUrl']
                ?? $entry['fileUrl']
                ?? $entry['url']
                ?? $entry['path']
                ?? $entry['src']
                ?? $entry['foto']
                ?? null;
            if (is_string($url) && $url !== '') {
                $urls[] = $this->absolutisePhotoUrl($url);
            }
        }

        return array_values(array_unique(array_filter($urls)));
    }

    /**
     * Turn an API-returned photo path (e.g. /uploads/photo_barang/2026/02/12/x.jpg)
     * into a working CDN URL. The serving host is file.auction.fixture.invalid and the
     * path is rooted at /lelang/ — both differ from what the API returns.
     */
    public function absolutisePhotoUrl(string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        $base = rtrim((string) config('lelang.photo_base_url', 'https://file.auction.fixture.invalid'), '/');
        $rootPath = '/'.trim((string) config('lelang.photo_base_path', '/lelang'), '/');
        $path = '/'.ltrim($url, '/');


        if (str_starts_with($path, '/uploads/')) {
            $path = $rootPath.substr($path, strlen('/uploads'));
        } elseif (! str_starts_with($path, $rootPath.'/')) {
            $path = $rootPath.$path;
        }

        return $base.$path;
    }

    protected function browserHeaders(): array
    {
        return [
            'User-Agent' => (string) config(
                'lelang.user_agent',
                'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'
            ),
            'Referer' => (string) config('lelang.referer', 'https://auction.fixture.invalid/'),
            'Origin' => (string) config('lelang.origin', 'https://auction.fixture.invalid'),
            'Accept-Language' => 'id-ID,id;q=0.9,en;q=0.8',
        ];
    }
}
