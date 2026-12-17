<?php

namespace App\Services;

use App\Models\Property;
use App\Support\RupiahAmount;
use Illuminate\Support\Str;

/**
 * Build the caption that gets posted alongside the property video on every
 * connected Buffer channel.
 *
 * Public, NON-private fields only — never include private_details, komisi,
 * harga_nett, or anything that's not visible on the listing's public page.
 *
 * Structure (sections separated by blank lines for readable spacing on
 * Instagram / TikTok / Threads):
 *
 *   Dijual Vila Cantik di Blahbatuh
 *
 *   📍 Blahbatuh, Kabupaten Gianyar, Bali
 *
 *   💰 Rp 1.500.000.000           (replaced by the "comment info" CTA below
 *                                  when the BufferAccount sets hide_price)
 *
 *   📱 WA +62 812-3456-7890   (only when the BufferAccount sets whatsapp_number)
 *
 *   Spesifikasi:
 *   • Luas Tanah: 200 m²
 *   • Luas Bangunan: 120 m²
 *   • 3 Kamar Tidur, 2 Kamar Mandi
 *   • 2 Lantai · Carport untuk 1 mobil
 *   • Daya Listrik: 2200 VA · Air: PDAM
 *   • Hadap: Timur · Lebar Jalan: 6 meter
 *   • SHM
 *
 *   Detail tambahan dari listing (Property->detail_lainnya).
 *
 *   Keunggulan:
 *   • Dekat pantai
 *   • View sawah
 *
 *   #dijual #properti #bali #gianyar #rumah
 */
class BufferCaptionBuilder
{
    /**
     * @param  bool  $hidePrice  When true the price line is dropped and a
     *                           "comment info" call-to-action takes its place
     *                           (BufferAccount->hide_price, issue #407).
     */
    public static function build(Property $property, ?string $whatsappNumber = null, bool $hidePrice = false): string
    {
        $sections = [];

        $headline = self::headline($property);
        if ($headline !== '') {
            $sections[] = $headline;
        }

        $location = self::locationLabel($property);
        if ($location !== '') {
            $sections[] = '📍 '.$location;
        }

        if ($hidePrice || $property->hide_price) {
            // Price withheld on purpose — nudge viewers to comment so the post
            // earns engagement and the operator can DM the price privately.
            $sections[] = self::commentCta();
        } else {
            $price = self::priceLabel($property);
            if ($price !== '') {
                $sections[] = '💰 '.$price;
            }
        }

        $whatsapp = trim((string) ($whatsappNumber ?? ''));
        if ($whatsapp !== '') {
            $sections[] = '📱 WA '.$whatsapp;
        }

        $specs = self::specLines($property);
        if (! empty($specs)) {
            $sections[] = "Spesifikasi:\n".implode("\n", $specs);
        }

        $detail = PublicCaptionSanitizer::clean($property->publicText($property->detail_lainnya));
        if ($detail !== '') {
            $sections[] = $detail;
        }

        $selling = self::sellingPoints($property);
        if ($selling !== '') {
            $sections[] = "Keunggulan:\n".$selling;
        }

        $hashtags = self::hashtags($property);
        if ($hashtags !== '') {
            $sections[] = $hashtags;
        }

        // Blank line between every content line for readable spacing on
        // IG / TikTok / Threads — see CaptionFormatter.
        return CaptionFormatter::spaced(implode("\n", $sections));
    }

    /**
     * "Dijual Vila di Sanur" / "Disewakan Vila di Sanur".
     */
    public static function headline(Property $property): string
    {
        $verb = self::typeVerb($property);
        $title = trim($property->publicText($property->title));
        if ($title === '') {
            return $verb; // at minimum surface the type
        }
        // If the title already begins with the verb (operators sometimes
        // write "Dijual Rumah ..."), don't double it.
        if (Str::startsWith(Str::lower($title), Str::lower($verb))) {
            return $title;
        }

        return $verb.' '.$title;
    }

    private static function typeVerb(Property $property): string
    {
        return $property->type === 'Disewakan' ? 'Disewakan' : 'Dijual';
    }

    /**
     * Walk up to 3 ancestor levels — desa, kecamatan, kabupaten — and stop
     * before hitting the province root so the line doesn't end in "Bali"
     * which is implicit for this agency.
     */
    public static function locationLabel(Property $property): string
    {
        $location = $property->location;
        if (! $location) {
            return 'Bali'; // even with no location, anchor the listing to the agency's region
        }
        $parts = [];
        $current = $location;
        $guard = 0;
        while ($current && $guard++ < 3) {
            $name = trim((string) $current->name);
            if ($name !== '') {
                $parts[] = $name;
            }
            $current = $current->parent_id ? $current->parent()->first() : null;
        }
        // Always anchor the caption with "Bali" — this is a Bali-only agency
        // and the location chain stops at Kabupaten so the province isn't in
        // $parts. Skip if some operator already typed Bali in the chain.
        $alreadyHasBali = collect($parts)->contains(fn ($p) => mb_strtolower($p) === 'bali');
        if (! $alreadyHasBali) {
            $parts[] = 'Bali';
        }

        return implode(', ', $parts);
    }

    /**
     * Return just the Kabupaten or Kota name from the property's location
     * chain (e.g. "Gianyar", "Badung", "Denpasar"), stripping the leading
     * "Kabupaten "/"Kota " prefix. Used as the Instagram geolocation tag —
     * Instagram only accepts location-level tags, not desa/kecamatan.
     * Returns null if no Kabupaten/Kota ancestor is found.
     */
    public static function kabupatenLabel(Property $property): ?string
    {
        $current = $property->location;
        $guard = 0;
        while ($current && $guard++ < 5) {
            $name = trim((string) $current->name);
            if (preg_match('/^(Kabupaten|Kota)\s+(.+)$/iu', $name, $m)) {
                return trim($m[2]);
            }
            $current = $current->parent_id ? $current->parent()->first() : null;
        }

        return null;
    }

    public static function priceLabel(Property $property): string
    {
        if ($property->hide_price) {
            return '';
        }

        // Per-are listings (Tanah priced per 100 m²) display the per-are
        // rate as-is rather than the computed global total — operators want
        // buyers to see "Rp 100 juta/are" instead of a multiplied figure.
        if ($property->harga_per === 'are' && $property->harga_jual) {
            return self::formatRupiah((float) $property->harga_jual).'/are';
        }

        $amount = $property->harga_global ?? $property->harga_jual;
        if (! $amount) {
            return '';
        }

        // Disewakan describes the transaction, not the billing period. A
        // global rental amount may cover a month, year, or the entire lease
        // (#2066: Rp1.8bn for 30 years). No structured period exists here;
        // keep the amount neutral rather than inventing an annual price.
        return self::formatRupiah((float) $amount);
    }

    /**
     * Call-to-action shown in place of the price when an account opts to hide
     * it (issue #407). Asks viewers to comment "info" — comments boost the
     * post in the IG / TikTok / FB feed algorithm and open a DM thread where
     * the operator can share the price and full details privately.
     */
    public static function commentCta(): string
    {
        return '💬 Komentar "info" untuk detail lengkap & harga';
    }

    /**
     * Render a Rupiah amount in human-friendly Indonesian units:
     *     400_000_000   → "Rp 400 juta"
     *     1_500_000_000 → "Rp 1,5 miliar"
     *     1_000_000     → "Rp 1 juta"
     * Amounts under 1 juta fall back to the standard "Rp X.XXX.XXX" form
     * (no slot in our property listings has < 1M but we don't want to crash
     * if one ever shows up).
     */
    public static function formatRupiah(float $amount): string
    {
        return RupiahAmount::compact($amount);
    }

    /**
     * @return array<int, string>
     */
    public static function specLines(Property $property): array
    {
        $lines = [];

        $sizes = [];
        if ($property->luas_tanah) {
            // m² → are (÷ 100), Indonesian decimal separator, trailing zeros
            // stripped so 336 m² reads "Luas 3,36 are" and 200 m² reads
            // "Luas 2 are" (not "2,00 are").
            $sizes[] = 'Luas '.self::formatDecimal((float) $property->luas_tanah / 100).' are';
        }
        if ($property->luas_bangunan) {
            $sizes[] = 'LB '.self::formatDecimal((float) $property->luas_bangunan).' m²';
        }
        if (! empty($sizes)) {
            $lines[] = '• '.implode(' · ', $sizes);
        }

        $rooms = [];
        if ($property->jumlah_kamar) {
            $rooms[] = $property->jumlah_kamar.' Kamar Tidur';
        }
        if ($property->jumlah_kamar_mandi) {
            $rooms[] = $property->jumlah_kamar_mandi.' Kamar Mandi';
        }
        if (! empty($rooms)) {
            $lines[] = '• '.implode(', ', $rooms);
        }

        $floor = [];
        if ($property->jumlah_lantai) {
            $floor[] = $property->jumlah_lantai.' Lantai';
        }
        if ($property->carport) {
            $floor[] = 'Carport untuk '.$property->carport;
        }
        if (! empty($floor)) {
            $lines[] = '• '.implode(' · ', $floor);
        }

        $utility = [];
        if ($property->daya_listrik) {
            $utility[] = 'Listrik: '.$property->daya_listrik;
        }
        if ($property->air) {
            $utility[] = 'Air: '.$property->air;
        }
        if (! empty($utility)) {
            $lines[] = '• '.implode(' · ', $utility);
        }

        $orientation = [];
        $hadap = self::flatten($property->hadap_ke ?? []);
        if (! empty($hadap)) {
            $orientation[] = 'Hadap: '.implode(', ', $hadap);
        }
        if ($property->lebar_jalan) {
            $orientation[] = 'Lebar Jalan: '.self::formatDecimal((float) $property->lebar_jalan).' Meter';
        }
        if (! empty($orientation)) {
            $lines[] = '• '.implode(' · ', $orientation);
        }

        $extras = [];
        if ($property->akses_jalan) {
            $extras[] = 'Akses: '.$property->akses_jalan;
        }
        if ($property->zona) {
            $extras[] = 'Zona: '.$property->zona;
        }
        if ($property->hook) {
            $extras[] = 'Posisi Hook';
        }
        if (! empty($extras)) {
            $lines[] = '• '.implode(' · ', $extras);
        }

        // Sertifikat — SHM is the default unless explicitly opted out.
        if (! $property->shm_not_provided) {
            $lines[] = '• Sertifikat: SHM';
        }

        return $lines;
    }

    public static function sellingPoints(Property $property): string
    {
        $points = self::flatten($property->publicTexts($property->selling_points));
        $benefits = self::flatten($property->publicTexts($property->benefit_tambahan));
        $all = PublicCaptionSanitizer::cleanList(array_values(array_unique(array_merge($points, $benefits))));
        if (empty($all)) {
            return '';
        }

        return implode("\n", array_map(fn ($p) => '• '.$p, $all));
    }

    public static function hashtags(Property $property): string
    {
        $tags = ['#properti'];
        $tags[] = $property->type === 'Disewakan' ? '#disewakan' : '#dijual';

        $category = $property->category?->name;
        if ($category) {
            $tags[] = '#'.self::tagify($category);
        }

        $location = $property->location;
        $current = $location;
        $guard = 0;
        while ($current && $guard++ < 3) {
            $tag = self::tagify((string) preg_replace('/^(kabupaten|kota|kecamatan|desa)\s+/i', '', $current->name));
            if ($tag !== '') {
                $tags[] = '#'.$tag;
            }
            $current = $current->parent_id ? $current->parent()->first() : null;
        }
        $tags[] = '#bali';

        // De-dupe while preserving order.
        $seen = [];
        $out = [];
        foreach ($tags as $t) {
            $k = mb_strtolower($t);
            if (! isset($seen[$k]) && mb_strlen($t) > 1) {
                $seen[$k] = true;
                $out[] = $t;
            }
        }

        return implode(' ', $out);
    }

    /**
     * @param  mixed  $value
     * @return array<int, string>
     */
    private static function flatten($value): array
    {
        $items = (array) $value;

        return array_values(array_filter(array_map(
            fn ($v) => is_array($v) ? trim((string) ($v['value'] ?? '')) : trim((string) $v),
            $items,
        )));
    }

    private static function tagify(string $value): string
    {
        // "Buah Batu" → "buahbatu". Strip non-alphanumerics, lowercase.
        return mb_strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $value));
    }

    /**
     * Format a number for human-readable display in Indonesian locale (comma
     * as decimal separator), trimming trailing zeros and the decimal comma
     * so 3.36 → "3,36", 2.00 → "2", 6.50 → "6,5". Used wherever decimal
     * columns (luas_tanah, lebar_jalan, ...) would otherwise render as
     * "336.00" or "6.00" — they look like cents.
     */
    private static function formatDecimal(float $value): string
    {
        return RupiahAmount::decimal($value);
    }
}
