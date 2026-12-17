<?php

namespace App\Console\Commands;

use App\Services\BufferSlotGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class BufferGenerateSlots extends Command
{
    protected $signature = 'buffer:generate-slots
                            {--date= : Generate slots for this YYYY-MM-DD instead of today}';

    protected $description = 'Pre-compute today\'s random posting slots for every active BufferAccount.';

    public function handle(BufferSlotGenerator $generator): int
    {
        $tz = config('app.timezone');
        $date = $this->option('date')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->option('date'), $tz)->startOfDay()
            : CarbonImmutable::now($tz)->startOfDay();

        $count = $generator->generateForDate($date);
        $this->info("buffer:generate-slots: inserted {$count} slot(s) for {$date->toDateString()}.");
        return self::SUCCESS;
    }
}
