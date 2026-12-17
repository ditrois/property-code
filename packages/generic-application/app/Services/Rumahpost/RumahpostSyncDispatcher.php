<?php

namespace App\Services\Rumahpost;

use App\Jobs\SyncPropertiesToRumahpost;
use App\Models\Property;
use App\Models\RumahpostConnection;

/**
 * Decides when a property change is worth telling RumahPost about, and fans the
 * resulting sync out to every connection.
 *
 * Fan-out is per connection because the eligible set is not user-scoped: every
 * connected agent sees the same properties, so one edit affects all of them.
 */
class RumahpostSyncDispatcher
{
    /**
     * Columns the payload actually carries.
     *
     * Explicit rather than "anything changed" so bookkeeping writes —
     * `posted_on_rumah123_at`, `buyer_matching_analyzed_at`, `slug`,
     * `status_updated_at` — do not wake up RumahPost. Any column added to the
     * payload builder belongs here too.
     */
    private const WATCHED = [
        'title', 'type', 'status', 'priority', 'verified_at',
        'detail_lainnya', 'harga_jual', 'harga_per',
        'category_id', 'location_id', 'titik_koordinat',
        'luas_tanah', 'luas_bangunan', 'jumlah_kamar', 'jumlah_kamar_mandi',
        'jumlah_lantai', 'carport', 'daya_listrik', 'air', 'hadap_ke',
        'lebar_jalan', 'akses_jalan', 'lebar_depan', 'panjang', 'hook',
        'zona', 'shm_not_provided',
        'selling_points', 'benefit_tambahan', 'photos', 'video',
    ];

    public static function propertyCreated(Property $property): void
    {
        self::dispatchPartial($property->id);
    }

    public static function propertyUpdated(Property $property): void
    {
        if (! self::touchesPayload(array_keys($property->getChanges()))) {
            return;
        }

        self::dispatchPartial($property->id);
    }

    /**
     * A soft-deleted property has to be archived, and `partial` mode has no way
     * to say "this is gone" — absence only means something in `full` mode. So a
     * delete triggers a full sync instead.
     */
    public static function propertyDeleted(Property $property): void
    {
        if ($property->status !== 'Published') {
            // Never selected, so nothing on RumahPost's side to archive.
            return;
        }

        self::dispatchFull();
    }

    public static function dispatchPartial(int $propertyId): void
    {
        self::forEachConnection(fn (int $connectionId) => SyncPropertiesToRumahpost::dispatch(
            $connectionId,
            'partial',
            [$propertyId],
        ));
    }

    public static function dispatchFull(): void
    {
        self::forEachConnection(fn (int $connectionId) => SyncPropertiesToRumahpost::dispatch(
            $connectionId,
            'full',
        ));
    }

    /**
     * @param  array<int, string>  $changedColumns
     */
    public static function touchesPayload(array $changedColumns): bool
    {
        return array_intersect($changedColumns, self::WATCHED) !== [];
    }

    private static function forEachConnection(callable $dispatch): void
    {
        // Cheapest possible exit while credentials are unset, which is also
        // what keeps the whole integration inert in tests that do not opt in.
        if (! RumahpostConfig::enabled()) {
            return;
        }

        RumahpostConnection::query()
            ->pluck('id')
            ->each(fn ($id) => $dispatch((int) $id));
    }
}
