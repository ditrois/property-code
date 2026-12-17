<?php

namespace App\Services\ReadyVideos;

use App\Models\ReadyVideoCampaign;
use Carbon\CarbonImmutable;

class VideoSchedule
{
    public function matches(ReadyVideoCampaign $campaign, CarbonImmutable $day): bool
    {
        $start = $campaign->starts_at->setTimezone('Asia/Makassar');
        if ($day->startOfDay()->lt($start->startOfDay())) {
            return false;
        }

        return match ($campaign->recurrence) {
            'once' => $day->isSameDay($start),
            'daily' => ((int) $start->startOfDay()->diffInDays($day->startOfDay())) % max(1, (int) $campaign->interval_days) === 0,
            'weekly' => in_array($day->dayOfWeekIso, array_map('intval', $campaign->weekdays ?? []), true),
            'monthly' => $day->day === ($campaign->month_end === 'last' ? min($start->day, $day->daysInMonth) : $start->day),
            default => false,
        };
    }

    public function next(ReadyVideoCampaign $campaign, CarbonImmutable $after): ?CarbonImmutable
    {
        $start = $campaign->starts_at->setTimezone('Asia/Makassar');
        $day = $after->setTimezone('Asia/Makassar')->startOfDay()->max($start->startOfDay());
        for ($i = 0; $i <= 366; $i++, $day = $day->addDay()) {
            $candidate = $day->setTime($start->hour, $start->minute, $start->second);
            if ($candidate->lte($after) || ! $this->matches($campaign, $day)) {
                continue;
            }
            if ($campaign->expires_at && $candidate->gte($campaign->expires_at)) {
                return null;
            }
            if ($campaign->max_occurrences && $this->sequence($campaign, $candidate) > $campaign->max_occurrences) {
                return null;
            }

            return $candidate;
        }

        return null;
    }

    public function sequence(ReadyVideoCampaign $campaign, CarbonImmutable $at): int
    {
        $day = $campaign->starts_at->setTimezone('Asia/Makassar')->startOfDay();
        $end = $at->setTimezone('Asia/Makassar')->startOfDay();
        if ($day->diffInDays($end) > 3660) {
            throw new \DomainException('Jadwal lebih dari 10 tahun harus diperiksa ulang.');
        }
        $count = 0;
        while ($day->lte($end)) {
            $count += (int) $this->matches($campaign, $day);
            $day = $day->addDay();
        }

        return $count;
    }

    public function preview(ReadyVideoCampaign $campaign): array
    {
        $after = now()->toImmutable();
        $dates = [];
        for ($i = 0; $i < 10 && ($next = $this->next($campaign, $after)); $i++) {
            $dates[] = $next->format('d M Y H:i').' WITA';
            $after = $next;
        }

        return $dates;
    }
}
