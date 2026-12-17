<?php

namespace App\Services;

use App\BuildSafe\FixtureBufferTransport as BufferService;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Support\MediaStorage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Delete disposable renders only after every known destination has finished. */
class BufferGeneratedVideoRetention
{
    public static function generatedKey(?string $reference): ?string
    {
        $path = rawurldecode((string) parse_url((string) $reference, PHP_URL_PATH));
        if (! preg_match('~(?:\A|/)buffer/video/[A-Za-z0-9][A-Za-z0-9_.-]*\.mp4\z~D', $path)) {
            return null;
        }
        $key = MediaStorage::ownedKey((string) $reference);

        return is_string($key) && preg_match('~\Abuffer/video/[A-Za-z0-9][A-Za-z0-9_.-]*\.mp4\z~D', $key)
            ? $key : null;
    }

    private static function lockName(string $key): string
    {
        return 'buffer-video-retention:'.hash('sha256', $key);
    }

    /**
     * Journal BEFORE the HTTP write, including manual test posts whose UI later
     * clears its video reference. A timeout/worker kill leaves an explicit hold.
     *
     * @return array<int, int>
     */
    public function begin(BufferAccount $account, array $posts): array
    {
        $receipts = [];
        foreach (array_values($posts) as $index => $post) {
            $key = self::generatedKey($post['videoUrl'] ?? null);
            if ($key === null) {
                continue; // Original uploads, ready-video library and external URLs.
            }
            $receipts[$index] = Cache::lock(self::lockName($key), 120)->block(5, function () use ($account, $post, $key) {
                if (DB::table('buffer_generated_videos')->where('disk', media_disk_name())->where('video_key', $key)->whereNotNull('deleted_at')->exists()) {
                    throw new \DomainException('The temporary video expired; generate a new video before posting.');
                }

                return DB::table('buffer_video_submissions')->insertGetId([
                    'buffer_account_id' => $account->getKey(),
                    'video_key' => $key,
                    'channel_id' => $post['channelId'],
                    'buffer_post_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        }

        return $receipts;
    }

    public function accepted(array $receipts, array $results, bool $retried = false): void
    {
        foreach ($receipts as $index => $id) {
            if (filled($results[$index]['postId'] ?? null)) {
                DB::table('buffer_video_submissions')->where('id', $id)->update([
                    'buffer_post_id' => $results[$index]['postId'], 'outcome_uncertain' => $retried, 'updated_at' => now(),
                ]);
            } elseif (! $retried && ($results[$index]['confirmedFailure'] ?? false) === true) {
                DB::table('buffer_video_submissions')->where('id', $id)->update([
                    'confirmed_rejected_at' => now(), 'updated_at' => now(),
                ]);
            }
            // A missing ID alone is not evidence of failure. Keep it held.
        }
    }

    public function clean(Filesystem $disk, BufferService $buffer, int $hours, int $limit, bool $dryRun): array
    {
        $stats = ['deleted' => 0, 'bytes' => 0, 'protected' => 0, 'untracked' => 0, 'errors' => 0, 'lookup_errors' => 0, 'newly_tracked' => 0, 'legacy_review' => 0];
        $inventory = app(BufferGeneratedVideoInventory::class);
        $discovered = $inventory->discover($disk, media_disk_name(), $dryRun);
        $stats['newly_tracked'] = $dryRun ? 0 : count($discovered);
        $stats['untracked'] = $dryRun ? count($discovered) : 0;
        $renders = DB::table('buffer_generated_videos')->where('disk', media_disk_name())->whereNull('deleted_at')->get()->keyBy('video_key');
        $posts = BufferPost::whereNotNull('video_s3_key')->get();
        $submissions = DB::table('buffer_video_submissions')->whereNull('deleted_at')->get();
        $postGroups = $posts->groupBy(fn ($post) => self::generatedKey($post->video_s3_key) ?? '');
        $submissionGroups = $submissions->groupBy('video_key');
        $stats['legacy_review'] = $renders->filter(fn ($row, $key) => $row->origin === 'legacy'
            && $postGroups->get($key, collect())->isEmpty() && $submissionGroups->get($key, collect())->isEmpty())->count();
        // Legacy files without delivery evidence need review, not an API poll.
        // Do not let that permanent backlog consume the bounded cleanup slots.
        $ownedKeys = $renders->filter(fn ($row) => $row->origin === 'generated')->keys();
        $keys = $postGroups->keys()->merge($submissionGroups->keys())->merge($ownedKeys)->filter()->unique()->sort()->values();
        // Round-robin: an unresolved early file must not starve newer renders.
        $cursor = (string) Cache::get('buffer-video-retention:cursor', '');
        $selected = $keys->filter(fn ($key) => strcmp($key, $cursor) > 0)->take($limit);
        if ($selected->isEmpty()) {
            $selected = $keys->take($limit);
        }

        $proofs = [];
        foreach ($selected as $key) {
            $proofs[$key] = $this->references($postGroups->get($key, collect()), $submissionGroups->get($key, collect()));
        }
        [$remote, $stats['lookup_errors']] = $this->readStatuses($buffer, $proofs);
        foreach ($selected as $key) {
            $proof = $proofs[$key];
            $finished = $this->finishedAt($proof, $remote);
            $render = $renders->get($key);
            if ($proof === null && $render && $postGroups->get($key, collect())->isEmpty()
                && ! DB::table('buffer_video_submissions')->where('video_key', $key)->exists()) {
                try {
                    $finished = $inventory->unusedReadyAt($render, $disk);
                } catch (Throwable $e) {
                    $stats['errors']++;

                    continue;
                }
            }
            if ($finished === null || $finished->addHours($hours)->isAfter(now())) {
                $stats['protected']++;

                continue;
            }
            try {
                $deleted = Cache::lock(self::lockName($key), 120)->get(function () use ($key, $postGroups, $submissionGroups, $proof, $disk, $dryRun, $finished, $render) {
                    // Re-read under the same lock as submission journaling. A new
                    // attempt or a changed reference invalidates the proof.
                    $freshPosts = BufferPost::whereNotNull('video_s3_key')->get()
                        ->filter(fn ($post) => self::generatedKey($post->video_s3_key) === $key);
                    $freshSubmissions = DB::table('buffer_video_submissions')->where('video_key', $key)->whereNull('deleted_at')->get();
                    $freshRender = DB::table('buffer_generated_videos')->where('disk', media_disk_name())->where('video_key', $key)->first();
                    if ($this->fingerprint($freshPosts, $freshSubmissions, $freshRender) !== $this->fingerprint($postGroups->get($key, collect()), $submissionGroups->get($key, collect()), $render)
                        || $this->hasReusableReference($key)) {
                        return null;
                    }
                    $bytes = $disk->exists($key) ? $disk->size($key) : 0;
                    if ($dryRun) {
                        return $bytes;
                    }
                    if (! $disk->delete($key)) {
                        throw new \RuntimeException('Storage did not confirm render deletion.');
                    }
                    // Keep publication/post history; release only the temporary key.
                    foreach ($freshPosts as $post) {
                        BufferPost::whereKey($post->id)->where('video_s3_key', $post->video_s3_key)->update(['video_s3_key' => null]);
                    }
                    DB::table('buffer_video_submissions')->whereIn('id', $freshSubmissions->pluck('id'))->update(['deleted_at' => now(), 'updated_at' => now()]);
                    DB::table('buffer_generated_videos')->where('disk', media_disk_name())->where('video_key', $key)
                        ->update(['state' => 'deleted', 'deleted_at' => now(), 'updated_at' => now()]);
                    Log::info('Buffer generated video deleted after confirmed delivery', [
                        'key' => $key, 'bytes' => $bytes, 'finished_at' => $finished->toIso8601String(), 'destinations' => $proof,
                    ]);

                    return $bytes;
                });
                if (is_int($deleted)) {
                    $stats['deleted']++;
                    $stats['bytes'] += $deleted;
                } else {
                    $stats['protected']++;
                }
            } catch (Throwable $e) {
                $stats['errors']++;
                Log::warning('Buffer generated video cleanup deferred', ['key' => $key, 'exception' => $e::class]);
            }
        }
        if (! $dryRun && $selected->isNotEmpty()) {
            Cache::forever('buffer-video-retention:cursor', $selected->last());
        }

        return $stats;
    }

    private function fingerprint(Collection $posts, Collection $submissions, ?object $render = null): string
    {
        return hash('sha256', json_encode([
            $posts->sortBy('id')->map(fn ($p) => [$p->id, $p->status, $p->buffer_account_id, $p->video_s3_key, $p->buffer_update_id, $p->channel_results])->values()->all(),
            $submissions->sortBy('id')->map(fn ($s) => [$s->id, $s->buffer_account_id, $s->buffer_post_id, $s->channel_id, $s->outcome_uncertain, $s->confirmed_rejected_at])->values()->all(),
            $render ? [$render->id, $render->origin, $render->state, $render->bytes, $render->sha256, $render->uploaded_at, $render->deleted_at, $render->updated_at] : null,
        ], JSON_THROW_ON_ERROR));
    }

    /** null means some destination/attempt is unknown or can still be retried. */
    private function references(Collection $posts, Collection $submissions): ?array
    {
        $refs = [];
        foreach ($posts as $post) {
            if (! in_array($post->status, [BufferPost::STATUS_POSTED, BufferPost::STATUS_DELETED], true)
                || ! is_array($post->channel_results) || $post->channel_results === []) {
                return null;
            }
            if (filled($post->buffer_update_id) && ! collect($post->channel_results)->contains('postId', $post->buffer_update_id)) {
                return null;
            }
            foreach ($post->channel_results as $r) {
                if (! is_array($r) || blank($r['postId'] ?? null) || blank($r['channelId'] ?? null) || filled($r['error'] ?? null)) {
                    return null; // Includes partial failures and missing destination IDs.
                }
                $id = $post->buffer_account_id.':'.$r['postId'];
                if (isset($refs[$id]) && $refs[$id]['channel'] !== (string) $r['channelId']) {
                    return null;
                }
                $refs[$id] = [
                    'account' => $post->buffer_account_id, 'post' => (string) $r['postId'], 'channel' => (string) $r['channelId'],
                    'cancelled' => $r['deletedAt'] ?? $r['nativeDeletedAt'] ?? $r['approvalCancelledAt'] ?? null,
                ];
            }
        }
        foreach ($submissions as $s) {
            if ($s->confirmed_rejected_at && blank($s->buffer_post_id) && ! $s->outcome_uncertain) {
                continue;
            }
            if (blank($s->buffer_post_id) || $s->outcome_uncertain) {
                return null; // Persisted before an unanswered write; never infer failure.
            }
            $id = $s->buffer_account_id.':'.$s->buffer_post_id;
            if (isset($refs[$id]) && $refs[$id]['channel'] !== $s->channel_id) {
                return null;
            }
            $refs[$id] ??= ['account' => $s->buffer_account_id, 'post' => $s->buffer_post_id, 'channel' => $s->channel_id, 'cancelled' => null];
        }

        return $refs === [] ? null : $refs;
    }

    private function readStatuses(BufferService $buffer, array $proofs): array
    {
        $refs = collect($proofs)->filter()->flatMap(fn ($proof) => array_values($proof))
            ->filter(fn ($r) => $r['cancelled'] === null)->unique(fn ($r) => $r['account'].':'.$r['post']);
        $remote = [];
        $errors = 0;
        foreach ($refs->groupBy('account') as $accountId => $destinations) {
            $account = BufferAccount::find($accountId);
            if (! $account) {
                continue;
            }
            foreach ($destinations->pluck('post')->chunk(10) as $ids) {
                $remaining = $ids->values()->all();
                while ($remaining !== []) {
                    try {
                        foreach ($buffer->getPosts($account, $remaining) as $id => $post) {
                            $remote[$accountId.':'.$id] = $post;
                        }
                        break;
                    } catch (Throwable $e) {
                        // One missing historical ID must not block the other nine.
                        if (preg_match('/Post not found for id: ([A-Za-z0-9_-]+)/', $e->getMessage(), $match)
                            && in_array($match[1], $remaining, true)) {
                            $remaining = array_values(array_diff($remaining, [$match[1]]));

                            continue;
                        }
                        Log::warning('Buffer video publication lookup deferred', ['account_id' => $accountId, 'exception' => $e::class]);
                        $errors++;

                        // Auth/quota/outage: keep these files and stop this account.
                        continue 3;
                    }
                }
            }
        }

        return [$remote, $errors];
    }

    private function finishedAt(?array $proof, array $remote): ?CarbonImmutable
    {
        if ($proof === null) {
            return null;
        }
        $latest = null;
        foreach ($proof as $id => $r) {
            $post = $remote[$id] ?? [];
            if ($r['cancelled'] === null && (($post['id'] ?? null) !== $r['post']
                || ($post['channelId'] ?? null) !== $r['channel'] || ! in_array($post['status'] ?? null, ['sent', 'error'], true))) {
                return null;
            }
            // Owner-approved terminal failure policy: a later retry must render
            // and upload again. Missing outcomes still never expire by age.
            $timestamp = $r['cancelled'] ?? (($post['status'] ?? null) === 'error' ? ($post['updatedAt'] ?? null) : ($post['sentAt'] ?? null));
            if (! is_string($timestamp)
                || ! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/D', $timestamp)) {
                return null;
            }
            try {
                $time = CarbonImmutable::parse($timestamp);
            } catch (Throwable) {
                return null;
            }
            if ($time->isFuture()) {
                return null;
            }
            $latest = $latest === null || $time->isAfter($latest) ? $time : $latest;
        }

        return $latest;
    }

    private function hasReusableReference(string $key): bool
    {
        // A manually attached test or reusable library asset is not disposable.
        foreach (BufferAccount::whereNotNull('test_video_s3_key')->pluck('test_video_s3_key') as $reference) {
            if (self::generatedKey($reference) === $key) {
                return true;
            }
        }
        foreach (DB::table('ready_videos')->pluck('storage_key') as $reference) {
            if (self::generatedKey($reference) === $key) {
                return true;
            }
        }
        // Include soft-deleted listings: original media retention is indefinite.
        $columns = ['photos', 'photo_shm', 'photo_denah', 'photo_zona', 'video'];
        $originals = DB::table('properties')->where(function ($query) use ($columns) {
            foreach ($columns as $column) {
                // Match the literal directory word, including JSON-escaped '/'.
                $query->orWhere($column, 'like', '%buffer%');
            }
        })->get($columns);
        foreach ($originals as $property) {
            foreach ($columns as $column) {
                foreach ((array) json_decode($property->{$column} ?? 'null', true) as $reference) {
                    if (is_string($reference) && self::generatedKey($reference) === $key) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
