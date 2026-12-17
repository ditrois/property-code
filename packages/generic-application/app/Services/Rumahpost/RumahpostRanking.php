<?php

namespace App\Services\Rumahpost;

use App\Models\Property;

/**
 * A mirror of RumahPost's `src/lib/property-sync/ranking.ts`.
 *
 * RumahPost decides the selection — only it knows `maxActiveListings` — so
 * this class never decides what goes live. It exists for two things property
 * cannot do without it:
 *
 *   1. A full sync is capped at 500 properties. Truncating in a different
 *      order than RumahPost ranks in would cut away listings RumahPost would
 *      have selected.
 *   2. The settings page has to explain why a listing sits where it does.
 *
 * Pure: no database, no clock. The same input always produces the same order,
 * which is what stops a daily re-sync from reshuffling live listings.
 */
class RumahpostRanking
{
    /** Lower sorts first. */
    private const PRIORITY_RANK = [
        Property::PRIORITY_HIGH => 0,
        Property::PRIORITY_PAID_ENDORSE => 1,
        Property::PRIORITY_MEDIUM => 2,
        Property::PRIORITY_LOW => 3,
    ];

    /**
     * An unknown or absent priority ranks last rather than being dropped: a
     * priority added in this repo must not silently remove listings.
     */
    private const NO_PRIORITY_RANK = 4;

    public static function priorityRank(?string $priority): int
    {
        if ($priority === null || $priority === '') {
            return self::NO_PRIORITY_RANK;
        }

        return self::PRIORITY_RANK[$priority] ?? self::NO_PRIORITY_RANK;
    }

    /**
     * Orders payload rows best-first.
     *
     * @param  array<int, array<string, mixed>>  $properties
     * @return array<int, array<string, mixed>>
     */
    public static function sort(array $properties): array
    {
        usort($properties, static fn (array $a, array $b): int => self::compare($a, $b));

        return $properties;
    }

    /**
     * Every tie-breaker is total, ending at `sourcePropertyId`, so the order
     * is determined by the data and never by input order.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function compare(array $a, array $b): int
    {
        $byPriority = self::priorityRank($a['priority'] ?? null) <=> self::priorityRank($b['priority'] ?? null);
        if ($byPriority !== 0) {
            return $byPriority;
        }

        $byVerified = self::time($b['verifiedAt'] ?? null) <=> self::time($a['verifiedAt'] ?? null);
        if ($byVerified !== 0) {
            return $byVerified;
        }

        $byUpdated = self::time($b['updatedAt'] ?? null) <=> self::time($a['updatedAt'] ?? null);
        if ($byUpdated !== 0) {
            return $byUpdated;
        }

        // String comparison, matching localeCompare on the RumahPost side.
        // Numeric ordering here would put the two sides out of step on exactly
        // the properties a truncated full sync cuts between.
        return strcmp((string) ($a['sourcePropertyId'] ?? ''), (string) ($b['sourcePropertyId'] ?? ''));
    }

    /**
     * Why a property ranks where it does, for the settings page.
     *
     * @param  array<string, mixed>  $property
     */
    public static function reason(array $property): string
    {
        $priority = $property['priority'] ?? null;
        $parts = [$priority !== null && $priority !== '' ? $priority : 'Tanpa prioritas'];

        if (! empty($property['verifiedAt'])) {
            $parts[] = 'diverifikasi '.substr((string) $property['verifiedAt'], 0, 10);
        } elseif (! empty($property['updatedAt'])) {
            $parts[] = 'diperbarui '.substr((string) $property['updatedAt'], 0, 10);
        }

        return implode(' · ', $parts);
    }

    /** A missing or unparseable timestamp sorts last. */
    private static function time(?string $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return strtotime($value) ?: 0;
    }
}
