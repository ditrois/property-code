<?php

namespace App\Console\Commands;

use App\Models\RumahpostConnection;
use App\Services\Rumahpost\RumahpostConfig;
use App\Services\Rumahpost\RumahpostSyncDispatcher;
use Illuminate\Console\Command;

/**
 * The daily full sync.
 *
 * Change-triggered partial syncs cover the normal case; this is what repairs
 * drift when one of them was lost — a queue failure, a change made while a
 * connection was down, a property deleted outside the app. It bounds how long
 * the two sides can disagree to one day.
 */
class RumahpostSyncDaily extends Command
{
    protected $signature = 'rumahpost:sync-daily';

    protected $description = 'Push a full eligible-property sync to every connected RumahPost account';

    public function handle(): int
    {
        if (! RumahpostConfig::enabled()) {
            $this->warn('RumahPost integration is not configured (PROPERTY_CLIENT_ID / PROPERTY_CLIENT_SECRET). Nothing to do.');

            return self::SUCCESS;
        }

        $connections = RumahpostConnection::query()->count();

        if ($connections === 0) {
            $this->info('No RumahPost connections. Nothing to sync.');

            return self::SUCCESS;
        }

        RumahpostSyncDispatcher::dispatchFull();

        $this->info("Queued a full RumahPost sync for {$connections} connection(s).");

        return self::SUCCESS;
    }
}
