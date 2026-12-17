<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Auction;
use Carbon\CarbonInterface;

/** Pure public auction text assembly, independent of social posting services. */
final class AuctionCataloguePresentation
{
    public const PUBLISHED_DEADLINE_LEAD_DAYS = 2;

    public const MARKETPLACE_TITLE_MAX_CHARS = 100;

    public static function locationChain(Auction $auction): array
    {
        $parts = self::administrativeParts((string) ($auction->alamat ?? ''));

        if ($parts === []) {
            $parts = array_filter([self::cityLabel($auction)]);
        }

        $names = [];

        foreach ($parts as $part) {
            $name = trim((string) preg_replace(
                '/^(?:kabupaten|kota|kecamatan|kelurahan|desa)\s+/iu', '', $part
            ));

            if ($name !== '' && mb_strtolower($name) !== 'bali') {
                $names[] = $name;
            }
        }

        return $names;
    }

    public static function marketplaceTitle(Auction $auction): string
    {
        $title = self::headline($auction);

        if ($chain = self::locationChain($auction)) {
            $title .= ' di '.implode(', ', $chain);
        }

        if (mb_strlen($title) <= self::MARKETPLACE_TITLE_MAX_CHARS) {
            return $title;
        }

        // Trim whole place names off the tail rather than cutting mid-word.
        while (($cut = mb_strrpos($title, ', ')) !== false) {
            $title = mb_substr($title, 0, $cut);

            if (mb_strlen($title) <= self::MARKETPLACE_TITLE_MAX_CHARS) {
                return $title;
            }
        }

        return rtrim(mb_substr($title, 0, self::MARKETPLACE_TITLE_MAX_CHARS));
    }

    public static function publishedDeadline(Auction $auction): ?CarbonInterface
    {
        return $auction->batas_akhir_penawaran
            ?->timezone('Asia/Makassar')
            ->subDays(self::PUBLISHED_DEADLINE_LEAD_DAYS);
    }

    public static function headline(Auction $auction, bool $upper = false): string
    {
        $parts = ['Lelang', self::kindLabel($auction)];

        if ($area = self::areaLabel($auction)) {
            $parts[] = 'luas '.$area;
        }

        $headline = implode(' ', $parts);

        return $upper ? mb_strtoupper($headline) : $headline;
    }

    public static function kindLabel(Auction $auction): string
    {
        $kind = mb_strtolower(trim((string) ($auction->jenis_barang ?: $auction->category ?: '')));

        if ($kind === '') {
            return 'Properti';
        }

        if (str_contains($kind, 'bangunan') || str_contains($kind, 'rumah')) {
            return 'Rumah';
        }

        if (str_contains($kind, 'tanah')) {
            return 'Tanah';
        }

        return 'Properti';
    }

    public static function areaLabel(Auction $auction): ?string
    {
        $luas = (float) ($auction->luas ?? 0);

        if ($luas <= 0) {
            return null;
        }

        return format_number($luas / 100).' are';
    }

    public static function administrativeParts(string $alamat): array
    {
        $alamat = trim($alamat);

        if ($alamat === '') {
            return [];
        }

        // Each name runs until the next administrative label, a comma, or the
        // end — which is what makes an estate prefix or a house number in front
        // harmless.
        // PRO[VP]\w* rather than PROVINSI because upstream spells it three ways
        // across the live data: PROVINSI, PROPINSI and PROVINIS.
        $stop = '(?=\s*(?:,|$)|\s+(?:KECAMATAN|KEC\.?|KABUPATEN|KAB\.?|KOTA|PRO[VP]\w*\.?)\b)';

        $levels = [
            'Desa' => '(?:DESA|DS\.?)',
            'Kelurahan' => '(?:KELURAHAN|KEL\.?)',
            'Kecamatan' => '(?:KECAMATAN|KEC\.?)',
        ];

        $parts = [];

        foreach ($levels as $label => $pattern) {
            if (preg_match('/\b'.$pattern.'\s+(.+?)'.$stop.'/iu', $alamat, $matches)) {
                $name = self::cleanPlaceName($matches[1]);

                if ($name !== '') {
                    $parts[] = $label.' '.$name;
                }
            }
        }

        if (preg_match('/\b(KABUPATEN|KAB\.?|KOTA)\s+(.+?)'.$stop.'/iu', $alamat, $matches)) {
            $prefix = str_starts_with(mb_strtoupper($matches[1]), 'KOTA') ? 'Kota' : 'Kabupaten';
            $name = self::cleanPlaceName($matches[2]);

            if ($name !== '') {
                $parts[] = $prefix.' '.$name;
            }
        }

        return $parts;
    }

    public static function cityLabel(Auction $auction): ?string
    {
        $city = trim((string) ($auction->kota ?? ''));

        if ($city === '') {
            return null;
        }

        // Title-case the NAME first, then prefix. Prefixing first leaves
        // "Kabupaten GIANYAR", because the string is no longer all-caps and the
        // title-caser deliberately skips anything already mixed.
        foreach (['/^KAB\.?\s*/iu' => 'Kabupaten ', '/^KOTA\s+/iu' => 'Kota '] as $pattern => $prefix) {
            if (preg_match($pattern, $city)) {
                return $prefix.self::titleCase((string) preg_replace($pattern, '', $city));
            }
        }

        return self::titleCase($city);
    }

    public static function cleanPlaceName(string $value): string
    {
        $value = trim($value, " \t,.-");

        // Upstream annotates renamed districts in parentheses: "DENPASAR UTARA
        // (DH DENPASAR BARAT)" — "dahulu", formerly. The current name is the one
        // to publish, and the aside is what pushed one overlay line to 61
        // characters against a 37-character frame.
        $value = preg_replace('/\s*\([^)]*\)/u', '', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        $value = preg_replace('/\s+(?:PRO[VP]\w*\.?\s+)?BALI\s*$/iu', '', $value) ?? $value;

        return self::titleCase(trim($value, " \t,.-"));
    }

    public static function titleCase(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        // Upstream shouts ("KAB. GIANYAR", "TIDAK BERGERAK"). Only reformat when
        // it is all caps, so anything already sensibly cased is left alone.
        return $value === mb_strtoupper($value)
            ? mb_convert_case(mb_strtolower($value), MB_CASE_TITLE, 'UTF-8')
            : $value;
    }
}
