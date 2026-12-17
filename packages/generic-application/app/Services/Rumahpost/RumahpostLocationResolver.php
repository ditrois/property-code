<?php

namespace App\Services\Rumahpost;

use App\Models\Location;

/**
 * Turns a property's internal `location_id` into the BPS region names
 * RumahPost expects.
 *
 * The tree here is exactly four levels — Provinsi → Kabupaten/Kota →
 * Kecamatan → Desa/Kelurahan — and the seeded names already carry the
 * `Kabupaten` / `Kota` prefix BPS uses, so the names fall straight out of
 * depth from the root.
 *
 * Province and city are required. A property whose chain yields no city, or a
 * city carrying neither prefix, cannot be placed: a listing in the wrong
 * regency is worse than a listing that never went up, so it is rejected with
 * LOCATION_UNRESOLVED instead of being guessed at.
 */
class RumahpostLocationResolver
{
    /** BPS spells every second-level region one of these two ways. */
    private const CITY_PREFIXES = ['Kabupaten ', 'Kota '];

    /**
     * Resolved chains by location id. A full sync of 500 properties in the same
     * few villages would otherwise walk the same ancestors hundreds of times.
     *
     * @var array<int, array{province: string, city: string, district: ?string, village: ?string}|null>
     */
    private array $memo = [];

    /**
     * @return array{province: string, city: string, district: ?string, village: ?string}|null
     */
    public function resolve(?Location $location): ?array
    {
        if ($location === null) {
            return null;
        }

        if (array_key_exists($location->id, $this->memo)) {
            return $this->memo[$location->id];
        }

        return $this->memo[$location->id] = $this->resolveChain($location);
    }

    /**
     * @return array{province: string, city: string, district: ?string, village: ?string}|null
     */
    private function resolveChain(Location $location): ?array
    {
        $chain = $this->rootFirstChain($location);

        $province = $chain[0] ?? null;
        $city = $chain[1] ?? null;

        if ($province === null || $city === null) {
            return null;
        }

        if (! $this->hasCityPrefix($city)) {
            return null;
        }

        return [
            'province' => $province,
            'city' => $city,
            // Null when the property is attached at a shallower node than a
            // village. RumahPost treats both as optional.
            'district' => $chain[2] ?? null,
            'village' => $chain[3] ?? null,
        ];
    }

    /**
     * Names from the root down. Reuses the model's own ancestor walk, which
     * already guards against a cycle in `parent_id`.
     *
     * @return array<int, string>
     */
    private function rootFirstChain(Location $location): array
    {
        $names = [$location->name];

        foreach ($location->getAllParentIds() as $parentId) {
            $parent = Location::query()->find($parentId);
            if ($parent !== null) {
                array_unshift($names, $parent->name);
            }
        }

        return array_values(array_filter(
            array_map(static fn ($name) => trim((string) $name), $names),
            static fn (string $name): bool => $name !== '',
        ));
    }

    private function hasCityPrefix(string $city): bool
    {
        foreach (self::CITY_PREFIXES as $prefix) {
            if (str_starts_with($city, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
