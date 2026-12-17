<?php

namespace App\Console\Commands;

use App\Models\Auction;
use App\Services\Lelang\AuctionSocialQueue;
use Illuminate\Console\Command;

class EnforceAuctionSocialApproval extends Command
{
    protected $signature = 'lelang:enforce-social-approval';

    protected $description = 'Hold unapproved lots and cancel only tracked unsent Buffer posts; never delete published content.';

    public function handle(AuctionSocialQueue $queue): int
    {
        if ($queue->coolingDown()) {
            $this->info('Approval queue reconciliation paused: Buffer rate limit; posting remains held.');

            return self::SUCCESS;
        }
        $failed = 0;
        // Drain the legacy ledger gradually; prioritize active lots and never sweep all history in one tick.
        $auctions = Auction::withTrashed()->whereHas('bufferPosts', fn ($posts) => $posts->where('status', '!=', 'deleted'))
            ->where(fn ($q) => $q->whereNull('social_cleanup_checked_at')
                ->orWhere('social_cleanup_status', 'pending')
                ->orWhereColumn('deleted_at', '>', 'social_cleanup_checked_at')
                ->orWhere(fn ($orphan) => $orphan->where('social_review_status', 'approved')->whereNull('social_reviewed_by'))
                ->orWhere(fn ($retry) => $retry->where('social_cleanup_status', 'error')->where('social_cleanup_checked_at', '<', now()->subMinutes(15)))
                ->orWhereHas('bufferPosts', fn ($posts) => $posts->whereColumn('buffer_posts.updated_at', '>', 'auctions.social_cleanup_checked_at')))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('social_cleanup_checked_at')->orderBy('id')->limit(10)->get();
        foreach ($auctions as $auction) {
            if ($queue->coolingDown()) {
                break;
            }
            try {
                $queue->reconcile($auction->id);
                $failed += Auction::withTrashed()->find($auction->id)->social_cleanup_status === 'error' ? 1 : 0;
            } catch (\Throwable $exception) {
                report($exception);
                $failed++;
            }
        }
        $this->info('Approval queue reconciliation finished; '.$failed.' unresolved error(s).');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
