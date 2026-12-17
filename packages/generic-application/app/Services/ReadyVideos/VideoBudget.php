<?php

namespace App\Services\ReadyVideos;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\Property;
use App\Models\ReadyVideoDelivery;
use App\Services\BufferPropertySelector;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class VideoBudget
{
    /** Reservations count until proven not sent. Multi-channel occurrences count once per account. */
    public function reservations(BufferAccount $account, ?int $except = null): Collection
    {
        return ReadyVideoDelivery::where('buffer_account_id', $account->id)
            ->whereIn('status', ['submitting', 'uncertain', 'accepted', 'published'])
            ->where('due_at', '>', now()->subMonthsNoOverflow(3))
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->get(['id', 'property_ids', 'occurrence_key', 'due_at', 'status']);
    }

    public function counts(BufferAccount $account, ?int $except = null): array
    {
        $rows = $this->reservations($account, $except);
        $ids = $rows->flatMap(fn ($d) => $d->property_ids ?? [])->unique();
        if ($ids->isEmpty()) {
            return [];
        }
        $properties = Property::whereKey($ids)->get()->keyBy('id');
        $counts = [];
        foreach ($properties as $id => $property) {
            $cutoff = $this->cutoff($property);
            $counts[$id] = $rows->filter(fn ($d) => in_array($id, $d->property_ids ?? [], true) && $d->due_at->gt($cutoff))
                ->unique('occurrence_key')->count();
        }

        return $counts;
    }

    public function everPromoted(BufferAccount $account): array
    {
        $ids = [];
        foreach (ReadyVideoDelivery::where('buffer_account_id', $account->id)
            ->whereIn('status', ['accepted', 'published', 'uncertain', 'submitting'])->select('property_ids')->cursor() as $row) {
            foreach ($row->property_ids ?? [] as $id) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    public function cutoff(Property $property): CarbonInterface
    {
        return match ($property->priority) {
            Property::PRIORITY_HIGH, Property::PRIORITY_PAID_ENDORSE => now()->subDays(7),
            Property::PRIORITY_MEDIUM => now()->subMonthNoOverflow(),
            default => now()->subMonthsNoOverflow(3),
        };
    }

    public function dailyFull(BufferAccount $account, ?string $occurrence = null): bool
    {
        $regular = BufferPost::where('buffer_account_id', $account->id)->where('status', BufferPost::STATUS_POSTED)
            ->where('posted_at', '>=', now()->startOfDay())->count();
        $ready = $this->reservations($account)->filter(fn ($d) => $d->due_at->isToday() && $d->occurrence_key !== $occurrence)
            ->unique('occurrence_key')->count();

        return $regular + $ready >= max(0, (int) $account->posts_per_day);
    }

    public function assertAvailable(BufferAccount $account, array $propertyIds, string $occurrence): void
    {
        if ($this->dailyFull($account, $occurrence)) {
            throw new \DomainException('Batas posting harian akun telah tercapai.');
        }
        $sameOccurrence = $this->reservations($account)->where('occurrence_key', $occurrence)->isNotEmpty();
        if ($sameOccurrence) {
            return; // Another channel of this same occurrence already reserved the property budget.
        }
        $counts = $this->counts($account);
        foreach (Property::whereKey($propertyIds)->get() as $property) {
            $regular = BufferPost::where('buffer_account_id', $account->id)->where('property_id', $property->id)
                ->where('status', BufferPost::STATUS_POSTED)->where('posted_at', '>', $this->cutoff($property))->count();
            if ($regular + ($counts[$property->id] ?? 0) >= BufferPropertySelector::postingCapFor($property->priority)) {
                throw new \DomainException('Batas frekuensi properti #'.$property->id.' telah tercapai.');
            }
        }
    }
}
