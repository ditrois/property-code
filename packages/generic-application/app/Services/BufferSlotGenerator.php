<?php

namespace App\Services;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\BufferPostSlot;
use App\Services\Lelang\AuctionSelector;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pre-compute `posts_per_day` random timestamps for each active BufferAccount.
 *
 * The auto-post tick (every 5 minutes) looks for unclaimed slots whose
 * scheduled_at falls in the last 5 minutes — so the random schedule is
 * generated up-front each morning rather than recomputed every tick. Each
 * slot is linked immediately to a pending BufferPost, making the daily plan
 * and missed ticks visible in the website before the queue job starts.
 *
 * Slots are quantised to the 5-minute grid (00, 05, 10, …) so a slot can
 * never land between ticks.
 */
class BufferSlotGenerator
{
    private const WINDOW_START_HOUR = 7;  // 07:00 WITA

    private const WINDOW_END_HOUR = 22;   // 22:00 WITA — last possible slot is 21:55

    private const QUANTUM_MINUTES = 5;    // align with the auto-post tick

    /** Minimum gap between two slots for the same account, in minutes. */
    private const MIN_GAP_MINUTES = 45;

    /**
     * Generate slots for every active BufferAccount for the given local date.
     * Idempotent: if any slots already exist for that account+date, that
     * account is skipped (re-running won't double up).
     *
     * Returns the total number of slots inserted across all accounts.
     */
    public function generateForDate(?CarbonImmutable $date = null): int
    {
        $date ??= CarbonImmutable::now(config('app.timezone'))->startOfDay();
        $startOfDay = $date->startOfDay();
        $endOfDay = $date->endOfDay();

        $totalInserted = 0;

        BufferAccount::query()
            ->where('is_active', true)
            ->where('posts_per_day', '>', 0)
            ->chunkById(50, function ($accounts) use ($startOfDay, $endOfDay, $date, &$totalInserted) {
                foreach ($accounts as $account) {
                    if ($pause = app(BufferRateLimit::class)->blockedState($account)) {
                        Log::info('BufferSlotGenerator: account paused by Buffer API quota', [
                            'buffer_account_id' => $account->id,
                            'blocked_until' => $pause['until'],
                            'needs_review' => $pause['needs_review'],
                        ]);

                        continue;
                    }

                    $alreadyHas = BufferPostSlot::query()
                        ->where('buffer_account_id', $account->id)
                        ->whereBetween('scheduled_at', [$startOfDay, $endOfDay])
                        ->exists();
                    if ($alreadyHas) {
                        continue;
                    }
                    $slotCount = $account->posts_per_day;
                    if ($account->promote_lelang && ! $account->promote_loker_gianyar) {
                        $available = app(AuctionSelector::class)->availableCountFor($account);
                        $slotCount = min($slotCount, $available);

                        Log::info('BufferSlotGenerator: capped Lelang slots to selectable inventory', [
                            'buffer_account_id' => $account->id,
                            'configured_posts_per_day' => $account->posts_per_day,
                            'selectable_lots' => $available,
                            'scheduled_slots' => $slotCount,
                        ]);
                    }

                    $slots = $this->pickSlotsForDay($slotCount, $date);
                    foreach ($slots as $slotAt) {
                        DB::transaction(function () use ($account, $slotAt) {
                            $post = BufferPost::create([
                                'buffer_account_id' => $account->id,
                                'property_id' => null,
                                'status' => BufferPost::STATUS_PENDING,
                                'processing_stage' => 'scheduled',
                                'scheduled_at' => $slotAt,
                            ]);

                            BufferPostSlot::create([
                                'buffer_account_id' => $account->id,
                                'scheduled_at' => $slotAt,
                                'claimed_at' => null,
                                'buffer_post_id' => $post->id,
                            ]);
                        });
                        $totalInserted++;
                    }
                    Log::info('BufferSlotGenerator: slots created', [
                        'buffer_account_id' => $account->id,
                        'date' => $date->toDateString(),
                        'count' => count($slots),
                    ]);
                }
            });

        return $totalInserted;
    }

    /**
     * Pick N distinct 5-minute-quantised timestamps inside the daily window
     * [WINDOW_START_HOUR:00, WINDOW_END_HOUR:00), with at least
     * MIN_GAP_MINUTES between any two consecutive picks for the same
     * account. Uses the standard "pick N from a range with min-gap K" trick:
     * sample N positions from a smaller reduced range, then add the
     * cumulative gap back so consecutive picks land at least K apart.
     *
     * When N exceeds what the window+gap allows, count is clamped to the
     * maximum that fits — the form layer caps posts_per_day at 50 but we
     * defensively handle the edge anyway.
     *
     * @return array<int, CarbonImmutable>
     */
    public function pickSlotsForDay(int $count, CarbonImmutable $date): array
    {
        if ($count <= 0) {
            return [];
        }

        $tz = config('app.timezone');
        $windowStart = $date->setTimezone($tz)->setTime(self::WINDOW_START_HOUR, 0);
        $windowEnd = $date->setTimezone($tz)->setTime(self::WINDOW_END_HOUR, 0);

        // Use raw timestamps — Carbon 3 made diffInMinutes signed by default,
        // which broke this calculation when subject is later than argument.
        $totalMinutes = (int) (($windowEnd->getTimestamp() - $windowStart->getTimestamp()) / 60);
        $totalQuanta = (int) floor($totalMinutes / self::QUANTUM_MINUTES);
        $minGapQuanta = (int) ceil(self::MIN_GAP_MINUTES / self::QUANTUM_MINUTES);

        // Hard upper bound: with min-gap K, the most picks we can fit in
        // N positions is floor((N - 1) / K) + 1. For 15h × 12 quanta/h = 180
        // quanta and K = 9 quanta (45 min), that's 20.
        $maxCount = (int) floor(($totalQuanta - 1) / $minGapQuanta) + 1;
        $count = max(0, min($count, $maxCount));
        if ($count === 0) {
            return [];
        }

        // Sample N values WITH REPLACEMENT from the reduced range, then sort
        // and add the cumulative gap so consecutive picks land at least
        // minGap apart. Sampling without replacement breaks at the cap
        // (e.g. N=20 in 180 quanta with gap 9 → reduced range is only 9,
        // can't draw 20 distinct values). Repeats in the q-space map to
        // exactly-min-gap-apart positions after the transform, which is
        // the densest valid packing.
        $reducedRange = max(1, $totalQuanta - ($count - 1) * $minGapQuanta);
        $picked = [];
        for ($i = 0; $i < $count; $i++) {
            $picked[] = random_int(0, $reducedRange - 1);
        }
        sort($picked);
        foreach ($picked as $i => &$pos) {
            $pos += $i * $minGapQuanta;
        }
        unset($pos);

        return array_map(
            fn (int $i) => $windowStart->addMinutes($i * self::QUANTUM_MINUTES),
            $picked,
        );
    }
}
