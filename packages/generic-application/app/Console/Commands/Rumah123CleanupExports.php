<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Delete Rumah123 export zips from S3 once their signed URLs have expired.
 * GenerateRumah123Export uploads each zip to exports/rumah123/Y/m/d/<uuid>/...
 * and posts a 7-day signed URL into a GitHub issue. After 7 days the URL
 * stops working — the file just sits there using storage. 14-day default
 * gives a small buffer past URL expiry.
 *
 * No DB table tracks these, so we sweep by S3 LastModified directly.
 */
class Rumah123CleanupExports extends Command
{
    protected $signature = 'rumah123:cleanup-exports
                            {--retention-days=14 : Delete export zips older than this}
                            {--dry-run : Report what would be deleted without deleting}';

    protected $description = 'Delete Rumah123 export zips from S3 after the signed URL has expired.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays((int) $this->option('retention-days'));
        $disk = media_disk('private');

        // allFiles() lists recursively under the prefix. Exports volume is
        // ~5–20 files at any time, so the extra HEADs from lastModified()
        // are negligible — and using Storage's higher-level API means this
        // works against Storage::fake() in tests too.
        $count = 0;
        $bytes = 0;
        foreach ($disk->allFiles('exports/rumah123') as $key) {
            $lastModified = $disk->lastModified($key);
            if ($lastModified >= $cutoff->getTimestamp()) {
                continue;
            }
            $size = (int) $disk->size($key);
            if ($this->deleteFromS3($disk, $key, $dryRun)) {
                $count++;
                $bytes += $size;
            }
        }

        $prefix = $dryRun ? '[dry-run] would delete' : 'deleted';
        $this->info(sprintf(
            'rumah123:cleanup-exports: %s %d zip(s), %.2f MB.',
            $prefix,
            $count,
            $bytes / 1048576,
        ));

        return self::SUCCESS;
    }

    private function deleteFromS3($disk, string $key, bool $dryRun): bool
    {
        if ($dryRun) {
            $this->line("  would delete: {$key}");
            return true;
        }
        try {
            if (! $disk->delete($key)) {
                Log::warning('Rumah123CleanupExports: storage delete returned false', ['key' => $key]);

                return false;
            }
            return true;
        } catch (\Throwable $e) {
            Log::warning('Rumah123CleanupExports: S3 delete failed', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
