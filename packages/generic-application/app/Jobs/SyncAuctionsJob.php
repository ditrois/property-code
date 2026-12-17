<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;

final class SyncAuctionsJob implements ShouldQueue
{
    use Queueable;

    public function handle(): never
    {
        throw new LogicException('External fetch is not installed in the standalone fixture.');
    }
}
