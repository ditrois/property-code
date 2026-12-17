<?php

namespace App\Services\Lelang;

use App\Models\Auction;
use App\Models\BufferPost;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use Illuminate\Support\Facades\Cache;

class AuctionSocialQueue
{
    private const COOLDOWN_KEY = 'lelang-social-approval:buffer-cooldown';

    public function __construct(private BufferService $buffer, private AuctionSocialApproval $approval) {}

    public function coolingDown(): bool
    {
        return Cache::has(self::COOLDOWN_KEY);
    }

    private function rememberRateLimit(\Throwable $exception): void
    {
        if (str_contains($exception->getMessage(), '429') || str_contains($exception->getMessage(), 'RATE_LIMIT_EXCEEDED')) {
            // Shared across this verifier's accounts/workers; never change tokens or posting approval.
            Cache::put(self::COOLDOWN_KEY, true, now()->addMinutes(16));
        }
    }

    public function reconcile(int $auctionId): void
    {
        if ($this->coolingDown()) {
            return;
        }
        $this->approval->locked($auctionId, function () use ($auctionId) {
            $auction = Auction::withTrashed()->find($auctionId);
            if (! $auction) {
                return;
            }
            $errors = [];
            $manual = 0;
            $allowed = $auction->canBePostedToSocialMedia();
            $posts = $auction->bufferPosts()->with('bufferAccount')->where('status', '!=', BufferPost::STATUS_DELETED)->get()
                ->filter(fn ($post) => ! $allowed || $post->auction_review_fingerprint !== $auction->social_review_fingerprint);
            foreach ($posts->groupBy('buffer_account_id') as $accountPosts) {
                $account = $accountPosts->first()->bufferAccount;
                $ids = $accountPosts->flatMap(fn ($post) => collect($post->channel_results ?? []))
                    ->reject(fn ($result) => isset($result['deletedAt']) || isset($result['nativeDeletedAt']) || isset($result['approvalCancelledAt']) || isset($result['approvalRemovalReviewRequiredAt']))
                    ->pluck('postId')->filter()->unique()->values()->all();
                $legacyIds = $accountPosts->filter(fn ($post) => $post->buffer_update_id
                    && ! collect($post->channel_results ?? [])->contains('postId', $post->buffer_update_id))
                    ->pluck('buffer_update_id')->all();
                $ids = array_values(array_unique(array_merge($ids, $legacyIds)));
                $remote = [];
                $missing = [];
                try {
                    if ($ids !== [] && $account && ! $this->coolingDown()) {
                        $remaining = $ids;
                        while ($remaining !== [] && ! $this->coolingDown()) {
                            try {
                                $remote = $this->buffer->getPosts($account, $remaining);
                                break;
                            } catch (\Throwable $exception) {
                                // Buffer rejects the whole aliased query when one legacy ID
                                // is missing. Remove only the explicitly named requested ID
                                // and inspect the remaining posts; missing is not "deleted".
                                if (preg_match('/Post not found for id: ([A-Za-z0-9_-]+)/', $exception->getMessage(), $matches)
                                    && in_array($matches[1], $remaining, true)) {
                                    $missing[] = $matches[1];
                                    $remaining = array_values(array_diff($remaining, [$matches[1]]));

                                    continue;
                                }
                                throw $exception;
                            }
                        }
                    }
                } catch (\Throwable $exception) {
                    $this->rememberRateLimit($exception);
                    $errors[] = 'Buffer lookup failed; remote cancellation is unconfirmed.';
                    report($exception);
                }
                foreach ($accountPosts as $post) {
                    $results = $post->channel_results ?? [];
                    if ($post->buffer_update_id && ! collect($results)->contains('postId', $post->buffer_update_id)) {
                        $results[] = ['postId' => $post->buffer_update_id, 'channelId' => null, 'error' => null];
                    }
                    if ($results === [] && ($post->processing_stage === 'buffer_api' || $post->status === BufferPost::STATUS_POSTED)) {
                        $manual++;
                        $post->forceFill(['status' => $post->status === BufferPost::STATUS_POSTED ? $post->status : BufferPost::STATUS_HELD, 'processing_stage' => 'approval_removal_review',
                            'error_message' => 'Permintaan Buffer sebelumnya belum terkonfirmasi. Periksa Buffer manual; pembatalan belum terjamin.',
                        ])->saveQuietly();

                        continue;
                    }
                    foreach ($results as &$result) {
                        $id = $result['postId'] ?? null;
                        if (! $id && in_array($result['submissionState'] ?? null, ['submitting', 'unknown'], true)) {
                            $manual++;

                            continue;
                        }
                        if (! $id || isset($result['deletedAt']) || isset($result['nativeDeletedAt']) || isset($result['approvalCancelledAt'])) {
                            continue;
                        }
                        if (isset($result['approvalRemovalReviewRequiredAt'])) {
                            $manual++;

                            continue;
                        }
                        if (in_array((string) $id, $missing, true)) {
                            $result['approvalRemovalReviewRequiredAt'] = now()->toIso8601String();
                            $result['approvalCancellationError'] = 'ID tidak ditemukan di Buffer; periksa kanal tujuan manual. Ini bukan konfirmasi bahwa posting sudah terhapus.';
                            $manual++;

                            continue;
                        }
                        $upstream = $remote[(string) $id] ?? null;
                        if (! $upstream) {
                            $result['approvalCancellationError'] = 'Status Buffer belum dapat dikonfirmasi; jangan anggap sudah dibatalkan.';
                            $errors[] = $result['approvalCancellationError'];

                            continue;
                        }
                        // Never delete an already-published post as a side effect of a review.
                        if (! in_array($upstream['status'] ?? '', ['scheduled', 'draft', 'pending', 'notSent', 'queued'], true)) {
                            $result['approvalRemovalReviewRequiredAt'] = now()->toIso8601String();
                            $result['externalLink'] = $upstream['externalLink'] ?? null;
                            $result['bufferStatus'] = $upstream['status'] ?? null;
                            $result['approvalCancellationError'] = 'Posting sudah tayang atau status tidak pasti; tinjau penarikan secara manual.';
                            $manual++;

                            continue;
                        }
                        if (! in_array('deletePost', $upstream['allowedActions'] ?? [], true)) {
                            $result['approvalRemovalReviewRequiredAt'] = now()->toIso8601String();
                            $result['approvalCancellationError'] = 'Buffer tidak mengizinkan pembatalan; perlu tindakan manual.';
                            $manual++;

                            continue;
                        }
                        try {
                            if ($this->coolingDown()) {
                                $result['approvalCancellationError'] = 'Buffer mencapai batas API; pembatalan menunggu jeda otomatis.';
                                $errors[] = $result['approvalCancellationError'];

                                continue;
                            }
                            $this->buffer->deletePost($account, (string) $id);
                            $result['approvalCancelledAt'] = now()->toIso8601String();
                            $result['approvalCancellationError'] = null;
                        } catch (\Throwable $exception) {
                            $this->rememberRateLimit($exception);
                            $result['approvalCancellationError'] = 'Pembatalan Buffer gagal; perlu dicoba kembali.';
                            $errors[] = $result['approvalCancellationError'];
                            report($exception);
                        }
                    }
                    unset($result);
                    $outstanding = collect($results)->filter(fn ($r) => ($r['postId'] ?? null) && ! isset($r['deletedAt']) && ! isset($r['nativeDeletedAt']) && ! isset($r['approvalCancelledAt']));
                    $post->forceFill(['channel_results' => $results,
                        'status' => $outstanding->isEmpty() ? BufferPost::STATUS_HELD : $post->status,
                        'processing_stage' => $errors !== [] ? 'approval_cancel_error' : ($outstanding->isEmpty() ? 'approval_hold' : 'approval_removal_review'),
                        'error_message' => $auction->socialPostingBlockReason(),
                    ])->saveQuietly();
                }
            }
            $auction->forceFill(['social_cleanup_status' => $errors !== [] ? 'error' : ($manual ? 'manual_required' : 'complete'),
                'social_cleanup_checked_at' => now(),
                'social_cleanup_error' => $errors !== [] ? implode(' ', array_unique($errors)) : ($manual ? 'Ada posting yang harus ditinjau/dibatalkan manual; belum dihapus dari kanal tujuan.' : null),
            ])->saveQuietly();
        });
    }
}
