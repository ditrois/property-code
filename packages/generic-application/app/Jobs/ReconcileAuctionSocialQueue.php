<?php

namespace App\Jobs;

use App\Services\Lelang\AuctionSocialQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcileAuctionSocialQueue implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $auctionId) {}

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(AuctionSocialQueue $queue): void
    {
        $queue->reconcile($this->auctionId);
    }
}
