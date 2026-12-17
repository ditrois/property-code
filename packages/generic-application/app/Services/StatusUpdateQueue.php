<?php

namespace App\Services;

use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;

class StatusUpdateQueue
{
    private const PRIORITY_THRESHOLDS = [
        Property::PRIORITY_HIGH => 7,
        Property::PRIORITY_PAID_ENDORSE => 7,
        Property::PRIORITY_MEDIUM => 14,
        Property::PRIORITY_LOW => 30,
    ];

    /**
     * Return published properties whose status-update deadline has passed.
     * A positive overdue window requires that many full days after the
     * priority deadline, including the exact boundary. The dashboard's
     * default zero-day window retains its strict past-deadline behavior.
     * Priorities not covered by the business policy retain the legacy 7-day
     * cutoff until an explicit deadline is defined for them.
     */
    public static function query(int $overdueDays = 0): Builder
    {
        if ($overdueDays < 0) {
            throw new \InvalidArgumentException('Overdue days cannot be negative.');
        }
        $query = Property::query()->where('status', 'Published');
        $knownPriorities = array_keys(self::PRIORITY_THRESHOLDS);

        return $query->where(function (Builder $due) use ($knownPriorities, $overdueDays): void {
            foreach (self::PRIORITY_THRESHOLDS as $priority => $days) {
                $due->orWhere(function (Builder $group) use ($priority, $days, $overdueDays): void {
                    $group->where('priority', $priority);
                    self::wherePastDeadline($group, $days + $overdueDays, $overdueDays > 0);
                });
            }

            $due->orWhere(function (Builder $group) use ($knownPriorities, $overdueDays): void {
                $group->where(function (Builder $priority) use ($knownPriorities): void {
                    $priority->whereNull('priority')->orWhereNotIn('priority', $knownPriorities);
                });
                self::wherePastDeadline($group, 7 + $overdueDays, $overdueDays > 0);
            });
        });
    }

    public static function thresholdDays(?string $priority): int
    {
        return self::PRIORITY_THRESHOLDS[$priority] ?? 7;
    }

    private static function wherePastDeadline(Builder $query, int $days, bool $inclusive): void
    {
        $cutoff = now()->subDays($days);
        $operator = $inclusive ? '<=' : '<';

        $query->where(function (Builder $staleness) use ($cutoff, $operator): void {
            $staleness->where('status_updated_at', $operator, $cutoff)
                ->orWhere(function (Builder $neverUpdated) use ($cutoff, $operator): void {
                    $neverUpdated->whereNull('status_updated_at')
                        ->where('created_at', $operator, $cutoff);
                });
        });
    }
}
