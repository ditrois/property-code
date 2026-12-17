<?php

namespace App\Services;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\Property;

/**
 * Pick which Published property a given BufferAccount should post next.
 *
 * Rolling per-priority cap (per property, per account):
 *
 *   High Priority                → 2 posts / 7 days
 *   Medium Priority              → 1 post / calendar month
 *   Low Priority (or unset)      → 1 post / 3 calendar months
 *   Paid Endorse                 → 3 posts / 7 days (unchanged)
 *
 * Within the eligible pool we prefer properties never posted to this account
 * at all (random tiebreaker), then randomly pick any eligible property.
 * Cooldown is per-account: two BufferAccounts can independently post the same
 * property — confirmed with the user up-front.
 */
class BufferPropertySelector
{
    public const HIGH_WINDOW_DAYS = 7;

    public function pick(BufferAccount $account): ?Property
    {
        $reference = now()->toImmutable();
        $weeklyCutoff = $reference->subDays(self::HIGH_WINDOW_DAYS);
        $monthlyCutoff = $reference->subMonthNoOverflow();
        $quarterlyCutoff = $reference->subMonthsNoOverflow(3);

        // Filter each property's history using its CURRENT priority and the
        // matching rolling window. Aggregate in SQL rather than loading every
        // post from the last three months. At the exact cutoff the old post
        // has aged out, so the property can become eligible again.
        $recentCounts = BufferPost::query()
            ->join('properties', 'properties.id', '=', 'buffer_posts.property_id')
            ->where('buffer_posts.buffer_account_id', $account->id)
            ->where('buffer_posts.status', BufferPost::STATUS_POSTED)
            ->where(function ($query) use ($weeklyCutoff, $monthlyCutoff, $quarterlyCutoff) {
                $query->where(function ($query) use ($weeklyCutoff) {
                    $query->whereIn('properties.priority', [Property::PRIORITY_HIGH, Property::PRIORITY_PAID_ENDORSE])
                        ->where('buffer_posts.posted_at', '>', $weeklyCutoff);
                })->orWhere(function ($query) use ($monthlyCutoff) {
                    $query->where('properties.priority', Property::PRIORITY_MEDIUM)
                        ->where('buffer_posts.posted_at', '>', $monthlyCutoff);
                })->orWhere(function ($query) use ($quarterlyCutoff) {
                    $query->where(function ($query) {
                        $query->whereNull('properties.priority')
                            ->orWhereNotIn('properties.priority', [Property::PRIORITY_HIGH, Property::PRIORITY_PAID_ENDORSE, Property::PRIORITY_MEDIUM]);
                    })->where('buffer_posts.posted_at', '>', $quarterlyCutoff);
                });
            })
            ->select('buffer_posts.property_id', 'properties.priority')
            ->selectRaw('COUNT(*) as cnt')
            ->groupBy('buffer_posts.property_id', 'properties.priority')
            ->get();

        $readyCounts = app(\App\Services\ReadyVideos\VideoBudget::class)->counts($account);
        foreach ($recentCounts as $count) {
            $count->cnt += $readyCounts[$count->property_id] ?? 0;
            unset($readyCounts[$count->property_id]);
        }
        if ($readyCounts !== []) {
            foreach (Property::whereKey(array_keys($readyCounts))->get(['id', 'priority']) as $property) {
                $recentCounts->push((object) ['property_id' => $property->id, 'priority' => $property->priority, 'cnt' => $readyCounts[$property->id]]);
            }
        }
        $atCapIds = [];
        foreach ($recentCounts as $count) {
            if ($count->cnt >= self::postingCapFor($count->priority)) {
                $atCapIds[] = $count->property_id;
            }
        }

        // The video builder can use photos, floor plans, or videos, but an
        // empty JSON array is not media. A non-null check alone repeatedly
        // selects photo-less properties and fails every account's job.
        $base = Property::query()
            ->where('status', 'Published')
            ->whereNotIn('id', $atCapIds)
            ->where(function ($query) {
                $query->whereJsonLength('photos', '>', 0)
                    ->orWhereJsonLength('photo_denah', '>', 0)
                    ->orWhereJsonLength('video', '>', 0);
            });

        // Prefer properties that have never been posted to this account at
        // all, in random order. If none, randomly pick from the eligible pool.
        $never = (clone $base)
            ->whereNotIn('id', app(\App\Services\ReadyVideos\VideoBudget::class)->everPromoted($account))
            ->whereNotIn('id', function ($sub) use ($account) {
                $sub->from('buffer_posts')
                    ->select('property_id')
                    // Product/service posts have no property. A NULL in NOT IN
                    // would empty this pool and silently bypass first-post priority.
                    ->whereNotNull('property_id')
                    ->where('buffer_account_id', $account->id)
                    ->where('status', BufferPost::STATUS_POSTED);
            })
            ->inRandomOrder()
            ->first();

        if ($never) {
            return $never;
        }

        return $base->inRandomOrder()->first();
    }

    /**
     * Maximum posts within the priority's rolling window. Unset or unknown
     * priority uses the Low cap and three-month window.
     */
    public static function postingCapFor(?string $priority): int
    {
        return match ($priority) {
            Property::PRIORITY_HIGH => 2,
            Property::PRIORITY_PAID_ENDORSE => 3,
            default => 1,
        };
    }
}
