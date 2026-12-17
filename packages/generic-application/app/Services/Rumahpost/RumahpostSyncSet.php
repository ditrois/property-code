<?php

namespace App\Services\Rumahpost;

use App\Models\Property;
use Illuminate\Database\Eloquent\Collection;

/**
 * Decides what a sync request actually contains.
 *
 * Eligibility takes no user: `PropertyResource::canView()` returns true for
 * every role that can reach properties at all, on every record, so every
 * connected agent's eligible set is the same. Narrowing it here would invent a
 * permission rule that exists nowhere else in the app — the drift the
 * push-direction decision exists to prevent. See the design doc.
 *
 * Both modes return the same shape so the job and the settings page read the
 * result the same way.
 */
class RumahpostSyncSet
{
    public function __construct(private readonly RumahpostPayloadBuilder $builder = new RumahpostPayloadBuilder) {}

    /**
     * The complete eligible set: Published properties only, ranked, truncated
     * to RumahPost's batch cap.
     *
     * Non-Published properties are deliberately absent. `full` mode already
     * archives whatever is missing, so sending a Sold listing would only spend
     * a batch slot a Published one needs.
     *
     * @return array{properties: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>, truncated: int, eligible: int}
     */
    public function full(): array
    {
        $result = $this->partition(
            Property::query()
                ->where('status', 'Published')
                ->with(['category', 'location'])
                ->get()
        );

        $limit = RumahpostConfig::fullSyncLimit();
        $ranked = RumahpostRanking::sort($result['properties']);

        return [
            'properties' => array_slice($ranked, 0, $limit),
            'rejected' => $result['rejected'],
            'truncated' => max(0, count($ranked) - $limit),
            'eligible' => $result['eligible'],
        ];
    }

    /**
     * Only the properties named, at whatever status they now hold — that is how
     * a listing which just went Sold gets archived immediately instead of
     * waiting for the next daily full sync.
     *
     * @param  array<int, int>  $propertyIds
     * @return array{properties: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>, truncated: int, eligible: int}
     */
    public function partial(array $propertyIds): array
    {
        $result = $this->partition(
            Property::query()
                ->whereIn('id', $propertyIds)
                ->with(['category', 'location'])
                ->get()
        );

        $limit = RumahpostConfig::fullSyncLimit();

        return [
            'properties' => array_slice($result['properties'], 0, $limit),
            'rejected' => $result['rejected'],
            'truncated' => max(0, count($result['properties']) - $limit),
            'eligible' => $result['eligible'],
        ];
    }

    /** How many properties a full sync would consider before validation. */
    public function eligibleCount(): int
    {
        return Property::query()->where('status', 'Published')->count();
    }

    /**
     * Splits a set into payloads that can be sent and properties that cannot,
     * each with the reason a user can act on.
     *
     * @param  Collection<int, Property>  $properties
     * @return array{properties: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>, eligible: int}
     */
    private function partition(Collection $properties): array
    {
        $payloads = [];
        $rejected = [];

        foreach ($properties as $property) {
            $reason = $this->builder->rejectionReason($property);

            if ($reason !== null) {
                $rejected[] = [
                    'sourcePropertyId' => (string) $property->id,
                    'reason' => $reason,
                ];

                continue;
            }

            $payloads[] = $this->builder->build($property);
        }

        return [
            'properties' => $payloads,
            'rejected' => $rejected,
            'eligible' => $properties->count(),
        ];
    }
}
