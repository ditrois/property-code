<?php

namespace App\Console\Commands;

use App\Models\Auction;
use App\Models\BufferPost;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use App\Support\AuctionCataloguePresentation as LelangCaptionBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CleanupAuctionSocialPosts extends Command
{
    protected $signature = 'lelang:cleanup-social-posts {--dry-run}';

    protected $description = 'Disable expired auction promotion and delete its tracked Buffer posts';

    public function handle(BufferService $buffer): int
    {
        // The caption deliberately publishes a date two days before the real
        // deadline. It is date-only, so keep the post for that entire WITA day
        // and remove it from the following midnight. The old `now()->addDays(2)`
        // comparison removed posts part-way through the date shown to users.
        $cutoff = now('Asia/Makassar')->startOfDay()
            ->addDays(LelangCaptionBuilder::PUBLISHED_DEADLINE_LEAD_DAYS);
        $auctions = Auction::query()
            ->whereNotNull('batas_akhir_penawaran')
            ->where('batas_akhir_penawaran', '<', $cutoff)
            ->where(function ($query): void {
                $query->where('status', Auction::STATUS_ACTIVE)
                    ->orWhereHas('bufferPosts', fn ($posts) => $posts
                        ->whereNotIn('status', [BufferPost::STATUS_DELETED]));
            })
            ->with(['bufferPosts.bufferAccount'])
            ->get();

        $deleted = 0;
        $deletable = 0;
        $nativeRequired = 0;
        $failed = 0;
        $remotePosts = [];
        $lookupErrors = [];

        $postsByAccount = $auctions->flatMap->bufferPosts
            ->filter(fn (BufferPost $post): bool => $post->status !== BufferPost::STATUS_DELETED)
            ->groupBy('buffer_account_id');
        foreach ($postsByAccount as $posts) {
            $account = $posts->first()->bufferAccount;
            $postIds = $posts->flatMap(fn (BufferPost $post) => collect($post->channel_results ?? [])
                ->reject(fn (array $result): bool => isset($result['deletedAt']) || isset($result['nativeDeletedAt']))
                ->pluck('postId')
                ->filter())
                ->unique()
                ->values()
                ->all();
            if ($postIds === []) {
                continue;
            }

            try {
                $remotePosts += $buffer->getPosts($account, $postIds);
            } catch (\Throwable $e) {
                foreach ($postIds as $postId) {
                    $lookupErrors[(string) $postId] = $e->getMessage();
                }
            }
        }

        foreach ($auctions as $auction) {
            if (! $this->option('dry-run') && $auction->social_posting_enabled) {
                $auction->forceFill([
                    'social_posting_enabled' => false,
                    'social_posting_disabled_reason' => 'Tanggal penawaran yang ditampilkan di promosi sudah lewat.',
                    'social_posting_disabled_at' => now(),
                ])->save();
            }

            foreach ($auction->bufferPosts as $post) {
                if ($post->status === BufferPost::STATUS_DELETED) {
                    continue;
                }

                $results = collect($post->channel_results ?? [])->map(function (array $result) use ($buffer, $post, $remotePosts, $lookupErrors, &$deleted, &$deletable, &$nativeRequired, &$failed): array {
                    $postId = $result['postId'] ?? null;
                    if (! $postId || isset($result['deletedAt']) || isset($result['nativeDeletedAt'])) {
                        return $result;
                    }

                    $remote = $remotePosts[(string) $postId] ?? null;
                    if ($remote === null) {
                        $result['deleteError'] = $lookupErrors[(string) $postId]
                            ?? 'Buffer returned no post data for '.$postId.'.';
                        $failed++;

                        return $result;
                    }

                    $result['bufferStatus'] = $remote['status'] ?? null;
                    $result['externalLink'] = $remote['externalLink'] ?? null;
                    $result['channelService'] = $remote['channelService'] ?? null;
                    $result['channelName'] = data_get($remote, 'channel.displayName')
                        ?: data_get($remote, 'channel.name');
                    $result['channelLink'] = data_get($remote, 'channel.externalLink');

                    $allowedActions = $remote['allowedActions'] ?? [];
                    if (! in_array('deletePost', $allowedActions, true)) {
                        $result['nativeCleanupRequiredAt'] ??= Carbon::now()->toIso8601String();
                        $result['deleteError'] = 'Buffer cannot delete a sent post; delete it on the destination channel.';
                        $nativeRequired++;

                        return $result;
                    }

                    $deletable++;
                    if ($this->option('dry-run')) {
                        return $result;
                    }

                    try {
                        $buffer->deletePost($post->bufferAccount, (string) $postId);
                        $result['deletedAt'] = Carbon::now()->toIso8601String();
                        $result['deleteError'] = null;
                        $deleted++;
                    } catch (\Throwable $e) {
                        $result['deleteError'] = $e->getMessage();
                        $failed++;
                    }

                    return $result;
                })->values()->all();

                if ($this->option('dry-run')) {
                    continue;
                }

                $successfulIds = collect($results)->whereNotNull('postId');
                $allDeleted = $successfulIds->isEmpty()
                    || $successfulIds->every(fn (array $result): bool => isset($result['deletedAt']) || isset($result['nativeDeletedAt']));

                $post->forceFill([
                    'channel_results' => $results,
                    'status' => $allDeleted ? BufferPost::STATUS_DELETED : $post->status,
                    'processing_stage' => $allDeleted ? 'cleanup_completed' : 'cleanup_partial',
                    'error_message' => $allDeleted ? null : 'One or more Buffer posts could not be deleted.',
                ])->save();
            }
        }

        $this->info(sprintf(
            '%s auction(s); %d Buffer post(s) deletable; %d deleted; %d native cleanup(s) required; %d failure(s)%s.',
            $auctions->count(),
            $deletable,
            $deleted,
            $nativeRequired,
            $failed,
            $this->option('dry-run') ? ' (dry run)' : '',
        ));

        return $failed === 0 && $nativeRequired === 0 ? self::SUCCESS : self::FAILURE;
    }
}
