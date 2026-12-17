<?php

namespace App\Services\Rumahpost;

/**
 * Translates this repo's Indonesian field values into RumahPost's wire
 * vocabulary.
 *
 * The translation lives here, at the source, rather than on the RumahPost
 * side: a mapping table on the far side goes stale the moment this repo adds
 * a value, whereas translating here makes an unmapped value a bug that this
 * repo's own tests catch.
 *
 * Pure and static on purpose — no models, no config, no clock — so the whole
 * table is covered by unit tests that need no database.
 *
 * An unrecognised input always returns null, never a guess. For the fields
 * RumahPost validates leniently that costs one dropped field; for `purpose`
 * and `propertyType` the caller must reject the property, because RumahPost
 * validates those as strict enums and one bad value fails the whole batch.
 */
class RumahpostVocabulary
{
    private const PURPOSES = [
        'Dijual' => 'JUAL',
        'Disewakan' => 'SEWA',
    ];

    private const PRICE_UNITS = [
        'global' => 'GLOBAL',
        'are' => 'PER_ARE',
    ];

    private const ROAD_ACCESS = [
        'Mobil' => 'MOBIL',
        'Motor' => 'MOTOR',
        'Jalan setapak' => 'JALAN_SETAPAK',
    ];

    private const WATER_SOURCES = [
        'PDAM' => 'PDAM',
        'Air Sumur' => 'SUMUR',
    ];

    private const LAND_ZONES = [
        'Kuning' => 'KUNING',
        'Hijau' => 'HIJAU',
        'Pink' => 'PINK',
        'Merah' => 'MERAH',
        'Ungu' => 'UNGU',
        'Biru' => 'BIRU',
    ];

    private const FACING_DIRECTIONS = [
        'Utara' => 'UTARA',
        'Timur Laut' => 'TIMUR_LAUT',
        'Timur' => 'TIMUR',
        'Tenggara' => 'TENGGARA',
        'Selatan' => 'SELATAN',
        'Barat Daya' => 'BARAT_DAYA',
        'Barat' => 'BARAT',
        'Barat Laut' => 'BARAT_LAUT',
    ];

    public static function purpose(?string $type): ?string
    {
        return self::PURPOSES[$type] ?? null;
    }

    /**
     * An unset or unrecognised unit means the price stands on its own, which
     * is what GLOBAL says. Defaulting beats dropping the price, and RumahPost
     * defaults the same way.
     */
    public static function priceUnit(?string $hargaPer): string
    {
        return self::PRICE_UNITS[$hargaPer] ?? 'GLOBAL';
    }

    public static function roadAccess(?string $aksesJalan): ?string
    {
        return self::ROAD_ACCESS[$aksesJalan] ?? null;
    }

    public static function waterSource(?string $air): ?string
    {
        return self::WATER_SOURCES[$air] ?? null;
    }

    public static function landZone(?string $zona): ?string
    {
        return self::LAND_ZONES[$zona] ?? null;
    }

    /**
     * @param  array<int, string>|null  $hadapKe
     * @return array<int, string>
     */
    public static function facingDirections(?array $hadapKe): array
    {
        $mapped = [];

        foreach ($hadapKe ?? [] as $direction) {
            $translated = self::FACING_DIRECTIONS[$direction] ?? null;
            if ($translated !== null) {
                $mapped[] = $translated;
            }
        }

        // array_values, in effect: the result must encode as a JSON array, not
        // an object with gaps where the unknown values were.
        return $mapped;
    }

    /**
     * This repo only records whether an SHM certificate exists, so SHM is the
     * only certificate it can honestly report. `shm_not_provided` means
     * unknown, and unknown is null rather than one of RumahPost's other
     * certificate values.
     */
    public static function certificate(?bool $shmNotProvided): ?string
    {
        return $shmNotProvided ? null : 'SHM';
    }

    /**
     * Resolves a RumahPost property type from category slugs.
     *
     * The category's own slug wins over its root's, so a specific category
     * ("ruko-pasar") can be mapped without disturbing everything else under
     * the same root.
     *
     * @param  array<string, string>  $overrides  from config('rumahpost.property_types')
     */
    public static function propertyType(?string $slug, ?string $rootSlug, array $overrides): ?string
    {
        foreach ([$slug, $rootSlug] as $candidate) {
            if ($candidate !== null && isset($overrides[$candidate])) {
                return $overrides[$candidate];
            }
        }

        return null;
    }
}
