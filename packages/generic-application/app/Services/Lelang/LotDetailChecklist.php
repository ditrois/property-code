<?php

namespace App\Services\Lelang;

use App\Models\Auction;

/**
 * What a lelang lot still needs before an agent can answer what a buyer asks —
 * issue #1054.
 *
 * A lot arrives from lelang.go.id with a title, a price, a schedule and photos,
 * and with none of the five facts below. This class is the only place the rule is
 * written: the task page's query, its nav badge, its "Yang Kurang" column and
 * the stored `detail_incomplete` flag all read from here, so a seventh item is a
 * one-line change that cannot leave the badge disagreeing with the list it sits
 * next to.
 */
class LotDetailChecklist
{
    /** Item key => the label a human sees. */
    public const ITEMS = [
        'maps' => 'Titik / Link Maps',
        'zona' => 'Zona',
        'akses_jalan' => 'Akses Jalan',
        'hadap_ke' => 'Hadap Ke',
        'photo_bidang' => 'Screenshot Bidang (Sentuh Tanahku)',
    ];

    /**
     * The item keys still outstanding, in ITEMS order.
     *
     * @return array<int, string>
     */
    public static function missing(Auction $lot): array
    {
        $unavailable = array_map('strval', (array) ($lot->detail_tidak_tersedia ?? []));

        return array_values(array_filter(
            array_keys(self::ITEMS),
            fn (string $key): bool => ! in_array($key, $unavailable, true)
                && ! self::isFilled($lot, $key),
        ));
    }

    /** @return array<int, string> */
    public static function missingLabels(Auction $lot): array
    {
        return array_map(fn (string $key): string => self::ITEMS[$key], self::missing($lot));
    }

    public static function isComplete(Auction $lot): bool
    {
        return self::missing($lot) === [];
    }

    private static function isFilled(Auction $lot, string $key): bool
    {
        return match ($key) {
            // Either half answers the question: whoever placed the pin has the
            // link, and some lots only ever come with a KPKNL map URL.
            'maps' => filled($lot->titik_koordinat) || filled($lot->link_gmaps),
            'photo_bidang' => is_array($lot->photo_bidang) && $lot->photo_bidang !== [],
            default => filled($lot->{$key}),
        };
    }
}
