<?php

namespace App\BuildSafe\Recurring;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use InvalidArgumentException;

class RecurringSchedule
{
    /** Return only the latest eligible occurrence, never an overdue backlog. */
    public function latestDue(array $task, CarbonImmutable $now, CarbonImmutable $startsAt): ?CarbonImmutable
    {
        if (($task['enabled'] ?? true) === false) {
            return null;
        }
        $now = $now->utc();
        $startsAt = $startsAt->utc();
        // A new family must not backfill an occurrence before its activation.
        // Preserve the later global cutover if an installation starts afterwards.
        if (array_key_exists('starts_at', $task)) {
            try {
                $value = $task['starts_at'];
                if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value)) {
                    throw new InvalidArgumentException;
                }
                $activation = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, 'UTC');
                if (! $activation || $activation->format('Y-m-d\TH:i:s\Z') !== $value) {
                    throw new InvalidArgumentException;
                }
            } catch (\Throwable) {
                throw new InvalidArgumentException('Task starts_at must be a valid UTC ISO timestamp.');
            }
            if ($activation->greaterThan($startsAt)) {
                $startsAt = $activation;
            }
        }
        if ($startsAt->greaterThan($now)) {
            return null;
        }

        $schedules = $task['schedules'] ?? [];
        if (! is_array($schedules) || $schedules === []) {
            throw new InvalidArgumentException('A recurring task requires UTC cron schedules.');
        }

        $latest = null;
        foreach ($schedules as $expression) {
            if (! is_string($expression) || ! CronExpression::isValidExpression($expression)) {
                throw new InvalidArgumentException('Invalid recurring task cron expression.');
            }

            $cron = new CronExpression($expression);
            $cursor = $now;
            // Optional date filters can exclude earlier cron candidates (e.g. 28-31).
            for ($attempt = 0; $attempt < 1500; $attempt++) {
                $due = CarbonImmutable::instance($cron->getPreviousRunDate($cursor, 0, true, 'UTC'))->utc();
                if ($due->lessThan($startsAt)) {
                    break;
                }

                if ($this->matchesConditions($task, $due)) {
                    if ($latest === null || $due->greaterThan($latest)) {
                        $latest = $due;
                    }
                    break;
                }

                $cursor = $due->subMinute();
                if ($attempt === 1499) {
                    throw new InvalidArgumentException('Recurring date filters exceeded the safe schedule search limit.');
                }
            }
        }

        return $latest;
    }

    private function matchesConditions(array $task, CarbonImmutable $due): bool
    {
        $conditions = $task['conditions'] ?? [];
        $calendarDate = $due->setTimezone($task['calendar_timezone'] ?? 'UTC');
        $interval = $task['calendar_interval'] ?? null;
        if ($interval !== null) {
            if (! is_array($interval) || ! is_int($interval['days'] ?? null) || $interval['days'] < 1) {
                throw new InvalidArgumentException('calendar_interval.days must be a positive integer.');
            }

            $anchor = $interval['anchor_date'] ?? null;
            if (! is_string($anchor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $anchor)
                || ! checkdate((int) substr($anchor, 5, 2), (int) substr($anchor, 8, 2), (int) substr($anchor, 0, 4))) {
                throw new InvalidArgumentException('calendar_interval.anchor_date must be a valid YYYY-MM-DD date.');
            }

            // Compare civil dates in UTC so DST cannot shorten a calendar day.
            $days = (int) CarbonImmutable::parse($anchor, 'UTC')->diffInDays(
                CarbonImmutable::parse($calendarDate->toDateString(), 'UTC'), false,
            );
            if ($days < 0 || $days % $interval['days'] !== 0) {
                return false;
            }
        }

        $calendarGuard = $task['calendar_guard'] ?? null;
        if ($calendarGuard !== null) {
            $matches = match ($calendarGuard) {
                'first-day' => $calendarDate->day === 1,
                'last-day' => $calendarDate->isLastOfMonth(),
                'quarter-first-day' => $calendarDate->day === 1 && in_array($calendarDate->month, [1, 4, 7, 10], true),
                default => throw new InvalidArgumentException('Unknown recurring calendar guard.'),
            };
            if (! $matches) {
                return false;
            }
        }
        $lastDay = $conditions['last_day_of_month'] ?? $task['last_day_of_month'] ?? false;
        if ($lastDay && ! $due->isLastOfMonth()) {
            return false;
        }

        $months = $conditions['quarter_months'] ?? $task['quarter_months'] ?? null;
        if ($months !== null) {
            if (! is_array($months) || $months === [] || array_filter($months, fn ($month) => ! is_int($month) || $month < 1 || $month > 12)) {
                throw new InvalidArgumentException('quarter_months must contain month numbers from 1 through 12.');
            }

            return in_array($due->month, $months, true);
        }

        return true;
    }
}
