<?php

namespace App\Console\Commands;

use App\Models\Auction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Moves finished lots out of `active`.
 *
 * "Finished" means the bidding deadline has passed — `batas_akhir_penawaran`,
 * not `tanggal_lelang`. Verified against production: `tanggal_lelang` is the
 * date bidding OPENS, and all 163 live lots had it in the past while their
 * deadlines sat a median of 30 days ahead. Ending lots by the open date would
 * have archived the entire live inventory on the next run.
 *
 * The retired lelang.go.id sync used to do this reconciliation as a side effect;
 * with lots entered by hand nothing did, so a lot stayed "active" forever after
 * its bidding closed — invisible to Buffer, because AuctionSelector requires a
 * live deadline, but still counted as inventory on the dashboard.
 *
 * Two things it deliberately does not do:
 *
 *   - Lots with no deadline are left alone. The old markEndedExcept archived
 *     every active lot with a null date whenever a fetch failed, which is data
 *     loss dressed as reconciliation. A missing deadline is an incompletely
 *     entered lot, and the dashboard already flags those for completion.
 *   - Archived lots are left alone. Archiving is a deliberate admin decision;
 *     rewriting it to `ended` would undo that every night.
 */
class ExpirePassedAuctions extends Command
{
    protected $signature = 'lelang:expire-passed';

    protected $description = 'Mark active auction lots as ended once their bidding deadline has passed';

    public function handle(): int
    {
        $query = Auction::query()
            ->where('status', Auction::STATUS_ACTIVE)
            ->whereNotNull('batas_akhir_penawaran')
            // A real timestamp with a meaningful time of day (production shows
            // 08:00 through 13:20 WITA), so the instant is the right comparison
            // here — unlike tanggal_lelang, which is date-granular.
            ->where('batas_akhir_penawaran', '<', now());

        $ids = $query->pluck('id');

        if ($ids->isEmpty()) {
            $this->info('No auction lots have passed their bidding deadline.');

            return self::SUCCESS;
        }

        // Re-queried by key rather than reusing the filtered builder, so the
        // update touches exactly the rows that were counted.
        $ended = Auction::query()->whereKey($ids)->update(['status' => Auction::STATUS_ENDED]);

        Log::info('lelang.expire_passed', ['ended' => $ended, 'auction_ids' => $ids->all()]);

        $this->info("Marked {$ended} auction lot(s) as ended.");

        return self::SUCCESS;
    }
}
