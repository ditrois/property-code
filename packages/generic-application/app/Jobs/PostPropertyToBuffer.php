<?php

namespace App\Jobs;

use App\Exceptions\AuctionPostingNotApproved;
use App\Exceptions\BufferQuotaPaused;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\BufferPostSlot;
use App\Services\BufferRateLimit;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use App\Services\Lelang\AuctionSelector;
use App\Services\Lelang\AuctionSocialApproval;
use App\BuildSafe\FixtureAuctionCaption as LelangCaptionBuilder;
use App\BuildSafe\FixtureAuctionVideoBuilder as PropertyVideoBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PostPropertyToBuffer implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * Wait a minute, then five, before retrying.
     *
     * With no backoff at all, issue #1069's retry fired 66 seconds after
     * #1068's 504 — straight back into the same Buffer outage, spending the
     * whole budget inside two minutes. reuseOrBuild() makes a retry cheap
     * enough that waiting out a wobble costs almost nothing.
     *
     * @var array<int, int>
     */
    public array $backoff = [60, 300];

    /**
     * Must stay below queue.connections.*.retry_after (660s), or the queue
     * hands a still-running job to a second worker and the third reservation
     * dies with MaxAttemptsExceededException — issue #1071.
     */
    public int $timeout = 600;

    /**
     * What the previous attempt had already produced, captured before this
     * attempt overwrites it. Null on the first attempt.
     *
     * @var array{subject: string, video_s3_key: ?string, stage: ?string}|null
     */
    private ?array $previousAttempt = null;

    public function __construct(public int $slotId) {}

    /** Serialize regular selection and posting so concurrent slots cannot exceed a cap. */
    public function middleware(): array
    {
        $account = BufferPostSlot::with('bufferAccount')->find($this->slotId)?->bufferAccount;
        if ($account?->promote_loker_gianyar) {
            // Share the property lock so switching modes cannot split concurrent slots.
            return [(new WithoutOverlapping('buffer-property-account:'.$account->id))->shared()->releaseAfter(660)->expireAfter(660)];
        }
        if (! $account || $account->promote_master_cpns || $account->promote_jasa_drone
            || $account->promote_sosmed_kos || $account->promote_lelang || $account->isSeratusArt()) {
            return [];
        }

        // Outlive the 600s job timeout, but allow recovery after a killed worker.
        return [(new WithoutOverlapping('buffer-property-account:'.$account->id))
            ->shared()->releaseAfter(660)->expireAfter(660)];
    }

    public function handle(
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
    ): void {
        $slot = BufferPostSlot::with('bufferAccount')->find($this->slotId);
        if (! $slot) {
            Log::warning('PostPropertyToBuffer: slot vanished', ['slot_id' => $this->slotId]);

            return;
        }
        $account = $slot->bufferAccount;
        if (! $account?->promote_lelang || ! str_starts_with((string) $account->name, 'Synthetic Buffer ')) {
            throw new \LogicException('This package accepts only a synthetic auction account.');
        }
        $existingPost = $slot->bufferPost;
        if (in_array($existingPost?->status, [BufferPost::STATUS_POSTED, BufferPost::STATUS_HELD], true)) {
            return;
        }
        if ($account && ! $account->is_active) {
            $post = $existingPost;
            if (! $post) {
                $post = BufferPost::create([
                    'buffer_account_id' => $account->id,
                    'status' => BufferPost::STATUS_PENDING,
                    'scheduled_at' => $slot->scheduled_at,
                ]);
                $slot->update(['buffer_post_id' => $post->id]);
            }
            $post->holdUnstartedForInactiveAccount();
            Log::info('PostPropertyToBuffer: inactive account; no posting or replay', [
                'slot_id' => $slot->id,
                'buffer_post_id' => $post->id,
                'buffer_account_id' => $account->id,
            ]);

            return;
        }
        if ($account && ($pause = app(BufferRateLimit::class)->blockedState($account))) {
            // A queued retry may itself be the only persisted evidence of the
            // 30d rejection. Do not overwrite that error or the next slot
            // would incorrectly think the cooldown had disappeared.
            if (! $existingPost || ! BufferRateLimit::isQuotaError($existingPost->error_message)) {
                $bufferPost = $existingPost ?? $this->beginAttempt($slot);
                $this->markFailed(
                    $bufferPost,
                    app(BufferRateLimit::class)->description($account),
                    'rate_limited',
                    deferReport: true,
                );
            }
            Log::info('PostPropertyToBuffer: skipped account during API quota pause', [
                'buffer_account_id' => $account->id,
                'slot_id' => $slot->id,
                'blocked_until' => $pause['until'],
            ]);

            return;
        }
        $bufferPost = $this->beginAttempt($slot);
        if (! $account || ! $account->is_active) {
            $this->markFailed($bufferPost, 'account inactive or missing', 'validation');
            Log::info('PostPropertyToBuffer: account inactive, skipping', [
                'slot_id' => $slot->id,
                'buffer_account_id' => $account?->id,
            ]);

            return;
        }
        $channelIds = $account->getSelectedChannelIds();
        if (empty($channelIds)) {
            $this->markFailed($bufferPost, 'no channels selected', 'validation');
            Log::info('PostPropertyToBuffer: no channels selected, skipping', [
                'buffer_account_id' => $account->id,
            ]);

            return;
        }

        // Lelang accounts post auction lots EVERY day INSTEAD of a property
        // listing — enabling the toggle turns off regular property auto-posting
        // for this account.
        if ($account->promote_lelang) {
            $this->handleLelang($bufferPost, $account, $channelIds, $videoBuilder, $buffer);

            return;
        }

        throw new \LogicException('Only the synthetic auction posting branch is installed.');
    }

    public function failed(\Throwable $exception): void
    {
        $post = BufferPostSlot::find($this->slotId)?->bufferPost;
        if (! $post || in_array($post->status, [BufferPost::STATUS_POSTED, BufferPost::STATUS_HELD], true)) {
            return;
        }

        // Nothing in handle() got far enough to record a reason — a
        // MaxAttemptsExceeded or a timeout kill. Take the queue's word for it.
        if (blank($post->error_message)) {
            $this->markFailed($post, $exception->getMessage(), deferReport: true);
        }

        $post->reportFailure();
    }

    private function beginAttempt(BufferPostSlot $slot): BufferPost
    {
        $post = $slot->bufferPost;

        if (! $post) {
            $post = BufferPost::create([
                'buffer_account_id' => $slot->buffer_account_id,
                'property_id' => null,
                'status' => BufferPost::STATUS_PENDING,
                'processing_stage' => 'scheduled',
                'scheduled_at' => $slot->scheduled_at,
            ]);
            $slot->update(['buffer_post_id' => $post->id]);
        }

        // Snapshot before the fill below wipes the attempt's bookkeeping, so
        // reuseOrBuild() can tell whether the video on the row belongs to the
        // same subject this attempt is about to post.
        $this->previousAttempt = [
            'subject' => $this->subjectOf($post),
            'video_s3_key' => $post->video_s3_key,
            'stage' => $post->processing_stage,
        ];

        if ($post->status !== BufferPost::STATUS_POSTED) {
            $post->fill([
                'status' => BufferPost::STATUS_PENDING,
                'processing_stage' => 'validation',
                'attempt_count' => $post->attempt_count + 1,
                'started_at' => $post->started_at ?? now(),
                'failed_at' => null,
                'error_message' => null,
                'channel_results' => ($post->auction_id || $post->loker_gianyar_listing_id) ? $post->channel_results : null,
                'scheduled_at' => $post->scheduled_at ?? $slot->scheduled_at,
            ])->save();
        }

        return $post;
    }

    /**
     * Everything that decides *what* this post is about. Two attempts sharing a
     * subject can share a rendered video; two that don't, can't.
     */
    private function subjectOf(BufferPost $post): string
    {
        return implode('|', [
            $post->property_id,
            $post->loker_gianyar_listing_id,
            $post->auction_id,
            $post->seratus_product_kode,
            $post->other_product_kind,
            $post->auction_id ? $post->auction_review_fingerprint : null,
        ]);
    }

    /**
     * Reuse the video the previous attempt rendered, when there is one and it
     * is still on S3 and it is for the same subject. Otherwise render.
     *
     * A Buffer-side 504 used to restart the job at media_generation and pay for
     * a second FFmpeg render: on 2026-08-15 property 263 was rendered twice two
     * minutes apart (issues #1060, #1062), orphaning the first file in S3. The
     * render is the most expensive part of the job and depends on nothing
     * Buffer returns, so a retry has no reason to repeat it.
     *
     * @param  \Closure(): string  $build
     */
    private function reuseOrBuild(BufferPost $post, \Closure $build): string
    {
        $previous = $this->previousAttempt;
        $key = $previous['video_s3_key'] ?? null;

        if ($key
            && $previous['subject'] === $this->subjectOf($post)
            && media_disk()->exists($key)
        ) {
            Log::info('PostPropertyToBuffer: reusing the previous attempt\'s video', [
                'buffer_post_id' => $post->id,
                'video_s3_key' => $key,
            ]);

            return $key;
        }

        return $build();
    }

    /**
     * Send the batch, minus any channel Buffer already posted on a previous
     * attempt.
     *
     * @param  array<int, array<string, mixed>>  $posts
     * @return array<int, array{channelId: string, postId: ?string, error: ?string}>
     */
    private function postBatch(
        BufferService $buffer,
        BufferAccount $account,
        BufferPost $bufferPost,
        array $posts,
    ): array {
        $known = ($bufferPost->auction_id || $bufferPost->loker_gianyar_listing_id) ? collect($bufferPost->channel_results ?? [])
            ->filter(fn ($result) => filled($result['postId'] ?? null) && ! isset($result['approvalCancelledAt']) && ! isset($result['deletedAt']))
            ->pluck('postId', 'channelId')->all() : [];
        $already = $known + $this->alreadyPostedChannels($buffer, $account, $bufferPost, $posts);

        $remaining = array_values(array_filter(
            $posts,
            fn (array $p): bool => ! isset($already[(string) $p['channelId']]),
        ));

        $results = $remaining === [] ? [] : $buffer->createPostBatch($account, $remaining);

        foreach ($already as $channelId => $postId) {
            $results[] = [
                'channelId' => (string) $channelId,
                'postId' => (string) $postId,
                'error' => null,
            ];
        }

        return $results;
    }

    /**
     * Ask Buffer which of these channels it already has a post for, when the
     * previous attempt died somewhere Buffer might have acted on it.
     *
     * Only a previous attempt that reached `buffer_api` can have left one
     * behind, so every other retry skips the request entirely.
     *
     * @param  array<int, array<string, mixed>>  $posts
     * @return array<string, string>
     */
    private function alreadyPostedChannels(
        BufferService $buffer,
        BufferAccount $account,
        BufferPost $bufferPost,
        array $posts,
    ): array {
        if (($this->previousAttempt['stage'] ?? null) !== 'buffer_api') {
            return [];
        }

        $since = $bufferPost->started_at ?? $bufferPost->created_at;
        if (! $since) {
            return [];
        }

        try {
            $found = $buffer->postedChannelsSince(
                $account,
                array_map(fn (array $p): string => (string) $p['channelId'], $posts),
                $since,
            );
        } catch (\Throwable $e) {
            // A safety net, not a gate. If Buffer cannot answer, post anyway:
            // a duplicate is visible and removable, a silently skipped day is
            // neither.
            Log::warning('PostPropertyToBuffer: could not reconcile the previous attempt', [
                'buffer_post_id' => $bufferPost->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        if ($found !== []) {
            Log::info('PostPropertyToBuffer: skipping channels Buffer already posted', [
                'buffer_post_id' => $bufferPost->id,
                'channels' => array_keys($found),
            ]);
        }

        return $found;
    }

    /**
     * @param  bool  $deferReport  True when this save is not the last word on the
     *                             post — either the caller is about to rethrow
     *                             and hand the queue another attempt, or it
     *                             files the issue itself straight after.
     */
    private function markFailed(
        BufferPost $post,
        string $reason,
        ?string $stage = null,
        bool $deferReport = false,
    ): void {
        $post->deferFailureReport = $deferReport;

        $post->fill([
            'status' => BufferPost::STATUS_FAILED,
            'processing_stage' => $stage ?? $post->processing_stage ?? 'unknown',
            'error_message' => mb_substr($reason, 0, 1000),
            'failed_at' => now(),
        ])->save();

        $post->deferFailureReport = false;
    }

    /**
     * Posts one auction lot as a reel.
     *
     * Reuses buildFromSources rather than the Property video path: an auction's
     * photos are a bare list of URLs, which is exactly what that method takes,
     * and it is already the route the Seratus Art and Jasa Drone posts use.
     */
    protected function handleLelang(
        BufferPost $bufferPost,
        BufferAccount $account,
        array $channelIds,
        PropertyVideoBuilder $videoBuilder,
        BufferService $buffer,
    ): void {
        $selector = app(AuctionSelector::class);
        $hasRemoteResults = collect($bufferPost->channel_results ?? [])->contains(fn ($result) => filled($result['postId'] ?? null));
        if ($bufferPost->auction_id && ($hasRemoteResults || ($this->previousAttempt['stage'] ?? null) === 'buffer_api')) {
            // A partially successful request belongs to its original lot/version.
            // Never relabel its remote IDs as another lot during a retry.
            $auction = Auction::find($bufferPost->auction_id);
            if (! $auction?->canBePostedToSocialMedia() || $bufferPost->auction_review_fingerprint !== $auction->social_review_fingerprint) {
                $bufferPost->forceFill(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'approval_hold',
                    'error_message' => 'Hasil Buffer lama perlu ditinjau; lot atau versi materi tidak lagi disetujui.',
                ])->save();

                return;
            }
        } else {
            $auction = $selector->pick($account);
        }

        if (! $auction) {
            $reason = $selector->reasonNoneEligible();
            $bufferPost->fill(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'approval_hold', 'error_message' => $reason])->save();
            Log::info('PostPropertyToBuffer: no eligible auction', [
                'buffer_account_id' => $account->id,
                'reason' => $reason,
                'breakdown' => $selector->ineligibilityBreakdown(),
            ]);

            return;
        }

        $reviewFingerprint = $auction->social_review_fingerprint;
        if ($bufferPost->auction_id !== $auction->id || $bufferPost->auction_review_fingerprint !== $reviewFingerprint) {
            // A retry selecting a different lot/version must not reuse the old render.
            $bufferPost->video_s3_key = null;
        }
        $bufferPost->fill([
            'property_id' => null,
            'auction_id' => $auction->id,
            'auction_review_fingerprint' => $reviewFingerprint,
            'processing_stage' => 'media_generation',
        ])->save();

        try {
            $videoKey = $this->reuseOrBuild($bufferPost, fn () => $videoBuilder->buildFromSources(
                array_values((array) ($auction->photos ?? [])),
                [],
                LelangCaptionBuilder::overlayLines($auction, $account->whatsapp_number),
                $account->watermark_text,
                'lelang-'.$auction->id,
                $account->audio_category,
            ));
            $bufferPost->video_s3_key = $videoKey;
            $bufferPost->processing_stage = 'buffer_api';
            $bufferPost->save();

            // Video generation can take several minutes. Re-check the complete
            // publishing boundary before making any Buffer API request: an
            // admin or sync may disable, archive or reprice the lot meanwhile.
            $auction = Auction::find($auction->id);
            if (! $auction || ! $auction->canBePostedToSocialMedia()) {
                $bufferPost->forceFill([
                    'status' => BufferPost::STATUS_HELD,
                    'processing_stage' => 'approval_hold',
                    'error_message' => $auction?->socialPostingBlockReason() ?? 'Lot lelang tidak ditemukan.',
                ])->save();

                return;
            }

            $videoUrl = media_url($videoKey);
            $caption = LelangCaptionBuilder::caption($auction, $account->whatsapp_number);

            $serviceByChannel = $buffer->resolveChannelServices($account);
            $posts = array_map(
                fn ($channelId) => [
                    'channelId' => $channelId,
                    'text' => $caption,
                    'videoUrl' => $videoUrl,
                    'now' => true,
                    'channelService' => $serviceByChannel[$channelId] ?? null,
                    'locationTag' => null,
                ],
                $channelIds,
            );
            $results = app(AuctionSocialApproval::class)->publish($auction->id, function () use ($buffer, $account, $bufferPost, $posts) {
                $results = $this->postBatch($buffer, $account, $bufferPost, $posts);
                $bufferPost->channel_results = $results;
                $bufferPost->save();

                return $results;
            }, $reviewFingerprint);

            $postedIds = [];
            $errors = [];
            foreach ($results as $result) {
                if ($result['postId'] !== null) {
                    $postedIds[] = $result['postId'];
                } else {
                    $errors[] = "{$result['channelId']}: ".$result['error'];
                }
            }

            if ($postedIds !== []) {
                $bufferPost->fill([
                    'status' => BufferPost::STATUS_POSTED,
                    'buffer_update_id' => $postedIds[0],
                    'posted_at' => now(),
                    'failed_at' => null,
                    'processing_stage' => 'completed',
                    'error_message' => $errors === []
                        ? null
                        : 'partial: '.mb_substr(implode(' | ', $errors), 0, 900),
                ])->save();

                Log::info('PostPropertyToBuffer: posted (lelang)', [
                    'buffer_account_id' => $account->id,
                    'auction_id' => $auction->id,
                    'channels_succeeded' => count($postedIds),
                    'channels_failed' => count($errors),
                ]);

                return;
            }

            throw new \RuntimeException(implode(' | ', $errors) ?: 'createPost returned no ids');
        } catch (\Throwable $e) {
            // Lelang used to swallow every Buffer failure here, so a transient
            if ($e instanceof AuctionPostingNotApproved) {
                $bufferPost->fill(['status' => BufferPost::STATUS_HELD, 'processing_stage' => 'approval_hold', 'error_message' => $e->getMessage()])->save();

                return;
            }
            // outage became a permanent lost slot after attempt one. Keep the
            // same retry contract as the other posting paths and only report
            // after the queue has exhausted its budget.
            $this->markFailed($bufferPost, $e->getMessage(), deferReport: true);
            Log::warning('PostPropertyToBuffer: failed (lelang)', [
                'buffer_account_id' => $account->id,
                'auction_id' => $auction->id,
                'error' => $e->getMessage(),
            ]);

            if (! $this->stopForQuota($bufferPost, $e)) {
                throw $e;
            }
        }
    }

    private function stopForQuota(BufferPost $post, \Throwable $exception): bool
    {
        if ($exception instanceof BufferQuotaPaused) {
            return true; // Local hold, not another upstream failure/incident.
        }
        if (BufferRateLimit::isQuotaError($exception->getMessage())) {
            $post->reportFailure();

            return true;
        }

        return false;
    }
}
