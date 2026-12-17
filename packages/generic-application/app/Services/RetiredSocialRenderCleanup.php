<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Historical asset retention only; no provider, account model, API or queue access. */
class RetiredSocialRenderCleanup
{
    public function run(Filesystem $disk, bool $dryRun): int
    {
        if (! Schema::hasTable('tiktok_posts')) {
            return 0;
        }

        $files = 0;
        DB::table('tiktok_posts')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', 'completed')->where('updated_at', '<', now()->subHours(48)))
                ->orWhere(fn ($q) => $q->where('status', 'failed')->where('updated_at', '<', now()->subDays(7))))
            ->where(fn ($q) => $q->whereNotNull('audio_path')->orWhereNotNull('video_path'))
            ->select(['id', 'audio_path', 'video_path'])
            ->chunkById(100, function ($posts) use ($disk, $dryRun, &$files): void {
                foreach ($posts as $post) {
                    foreach (['audio_path' => 'tiktok/audio/', 'video_path' => 'tiktok/video/'] as $column => $prefix) {
                        $key = $post->{$column};
                        if (! is_string($key) || ! str_starts_with($key, $prefix) || str_contains($key, '..')) {
                            continue; // Never delete original property files or arbitrary paths.
                        }
                        if ($dryRun) {
                            $files++;

                            continue;
                        }
                        try {
                            if ($disk->delete($key)) {
                                DB::table('tiktok_posts')->where('id', $post->id)->where($column, $key)->update([$column => null]);
                                $files++;
                            }
                        } catch (Throwable) {
                            Log::warning('Retired generated asset cleanup failed', ['post_id' => $post->id, 'column' => $column]);
                        }
                    }
                }
            });

        return $files;
    }
}
