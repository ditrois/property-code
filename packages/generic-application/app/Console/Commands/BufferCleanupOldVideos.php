<?php

namespace App\Console\Commands;

use App\Services\BufferGeneratedVideoRetention;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use App\Services\RetiredSocialRenderCleanup;
use App\Support\MediaStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class BufferCleanupOldVideos extends Command
{
    protected $signature = 'buffer:cleanup-old-videos
                            {--posted-retention-hours=1 : Hours after all destinations finish (sent/error/cancelled), minimum 1}
                            {--limit=100 : Maximum tracked generated files checked per run (1-500)}
                            {--dry-run : Verify and report without deleting files or changing business data}';

    protected $description = 'Remove temporary Buffer renders after confirmed delivery; retain uncertain files for review.';

    public function handle(BufferGeneratedVideoRetention $retention, BufferService $buffer): int
    {
        $hours = filter_var($this->option('posted-retention-hours'), FILTER_VALIDATE_INT);
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($hours === false || $hours < 1 || $limit === false || $limit < 1 || $limit > 500) {
            $this->error('Retention must be at least 1 hour; limit must be between 1 and 500.');

            return self::INVALID;
        }
        if (MediaStorage::writesPaused() || Cache::get('media:migration:frozen', false)) {
            $this->warn('Media writes are paused; cleanup skipped.');

            return self::SUCCESS;
        }
        $lock = Cache::lock('buffer-video-retention:run', 900);
        if (! $lock->get()) {
            $this->warn('Another Buffer video cleanup is running; skipped.');

            return self::SUCCESS;
        }
        try {
            $dryRun = (bool) $this->option('dry-run');
            $disk = media_disk();
            $stats = $retention->clean($disk, $buffer, $hours, $limit, $dryRun);
            // Preserve the separate retention for retired native generated assets.
            $retired = app(RetiredSocialRenderCleanup::class)->run($disk, $dryRun);
            $action = $dryRun ? '[dry-run] would delete' : 'deleted';
            $this->info("buffer:cleanup-old-videos: {$action} {$stats['deleted']} generated files ({$stats['bytes']} bytes); {$stats['protected']} protected; {$stats['untracked']} untracked; {$stats['newly_tracked']} newly tracked; {$stats['legacy_review']} legacy files retained for review; {$stats['errors']} errors; {$stats['lookup_errors']} lookup failures.");
            $this->info("Retired generated assets: {$action} {$retired} files; account/post history retained.");
            if (! $dryRun) {
                Log::info('Buffer video cleanup finished', $stats);
            }

            return $stats['errors'] === 0 && $stats['lookup_errors'] === 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
