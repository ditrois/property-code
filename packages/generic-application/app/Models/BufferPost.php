<?php

namespace App\Models;

use App\Jobs\ReconcileAuctionSocialQueue;
use App\BuildSafe\FixturePostingFailureReporter as PostingFailureReporter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BufferPost extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_HELD = 'held';

    public const STATUS_POSTED = 'posted';

    public const STATUS_FAILED = 'failed';

    public const STATUS_DELETED = 'deleted';

    /**
     * Set by a caller that is going to report this failure itself, so the
     * `saved` hook below stays quiet for this save.
     *
     * A queued post is marked failed once per attempt, and issue #1100 was
     * filed on attempt 1 of 3 — six minutes before PostPropertyToBuffer had
     * finished trying. A Buffer wobble that the next attempt rides out is not
     * news, and the issue it leaves behind is a false alarm nobody closes.
     * Not persisted; it describes this save, not the row.
     */
    public bool $deferFailureReport = false;

    protected $fillable = [
        'buffer_account_id',
        'property_id',
        'loker_gianyar_listing_id',
        'auction_id',
        'auction_review_fingerprint',
        'seratus_product_kode',
        'other_product_kind',
        'status',
        'buffer_update_id',
        'video_s3_key',
        'error_message',
        'processing_stage',
        'channel_results',
        'attempt_count',
        'scheduled_at',
        'started_at',
        'posted_at',
        'failed_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'posted_at' => 'datetime',
        'failed_at' => 'datetime',
        'channel_results' => 'array',
        'attempt_count' => 'integer',
    ];

    public function bufferAccount(): BelongsTo
    {
        return $this->belongsTo(BufferAccount::class);
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function postSlot(): HasOne
    {
        return $this->hasOne(BufferPostSlot::class);
    }

    /** Hold only untouched work. Never rewrite an earlier attempt/result. */
    public function holdUnstartedForInactiveAccount(): void
    {
        static::query()->whereKey($this->id)
            ->where('status', self::STATUS_PENDING)
            ->where('attempt_count', 0)
            ->whereNull('started_at')->whereNull('failed_at')->whereNull('posted_at')
            ->whereNull('buffer_update_id')->whereNull('video_s3_key')
            ->whereNull('channel_results')->whereNull('error_message')
            ->update([
                'status' => self::STATUS_HELD,
                'processing_stage' => 'account_inactive',
                'error_message' => 'Account inactive; scheduled work held without posting. No automatic replay on reactivation.',
            ]);
    }

    public function operationalStatus(): string
    {
        if ($this->status === self::STATUS_HELD) {
            return 'held';
        }
        if ($this->status === self::STATUS_FAILED) {
            return 'failed';
        }

        if ($this->status === self::STATUS_POSTED) {
            return $this->failedChannelCount() > 0 ? 'partial' : 'posted';
        }

        if ($this->started_at !== null) {
            return 'processing';
        }

        if ($this->scheduled_at?->isPast()) {
            return 'overdue';
        }

        return 'scheduled';
    }

    public function successfulChannelCount(): int
    {
        return collect($this->channel_results)->whereNotNull('postId')->count();
    }

    public function failedChannelCount(): int
    {
        return collect($this->channel_results)
            ->filter(fn (array $result): bool => ($result['postId'] ?? null) === null)
            ->count();
    }

    public function contentLabel(): string
    {
        if ($this->loker_gianyar_listing_id) {
            return 'Loker Gianyar #'.$this->loker_gianyar_listing_id;
        }
        if ($this->property) {
            return $this->property->title;
        }

        if ($this->auction) {
            return 'Lelang: '.$this->auction->title;
        }

        if ($this->seratus_product_kode) {
            return 'Seratus Art: '.$this->seratus_product_kode;
        }

        if ($this->other_product_kind) {
            if ($this->other_product_kind === BufferAccount::PRODUCT_MASTER_CPNS) {
                return 'Master CPNS';
            }

            return str($this->other_product_kind)->replace('_', ' ')->title()->toString();
        }

        return $this->contentType() === 'property' ? 'Listing properti belum dipilih' : 'Konten belum dipilih';
    }

    public function contentType(): string
    {
        if ($this->other_product_kind) {
            return $this->other_product_kind;
        }

        if ($this->loker_gianyar_listing_id || (! $this->property_id && ! $this->auction_id && ! $this->seratus_product_kode && $this->bufferAccount?->promote_loker_gianyar)) {
            return BufferAccount::PRODUCT_LOKER_GIANYAR;
        }

        if ($this->auction_id || $this->bufferAccount?->promote_lelang) {
            return 'lelang';
        }

        if ($this->seratus_product_kode || $this->bufferAccount?->isSeratusArt()) {
            return 'seratus_art';
        }

        if ($this->bufferAccount?->promote_master_cpns) {
            return BufferAccount::PRODUCT_MASTER_CPNS;
        }

        if ($this->bufferAccount?->promote_jasa_drone) {
            return BufferAccount::PRODUCT_JASA_DRONE;
        }

        if ($this->bufferAccount?->promote_sosmed_kos) {
            return BufferAccount::PRODUCT_SOSMED_KOS;
        }

        return 'property';
    }

    /**
     * File the GitHub issue for this post's current failure.
     *
     * Public because the terminal failure of a queued job is announced by the
     * job's `failed()` hook, not by a save — by then the row already says
     * `failed` and there is no transition left for the hook below to see.
     */
    public function reportFailure(): void
    {
        app(PostingFailureReporter::class)->report(
            PostingFailureReporter::KIND_POST,
            (string) $this->error_message,
            [
                'Akun' => $this->bufferAccount?->name,
                'Buffer account' => $this->buffer_account_id,
                'Property' => $this->property_id,
                'Lot lelang' => $this->auction_id,
                'Produk' => $this->other_product_kind,
                'Tahap' => $this->processing_stage,
                'Percobaan' => $this->attempt_count,
                'Video S3 key' => $this->video_s3_key,
                'Hasil per channel' => $this->channel_results,
                'Waktu' => $this->failed_at?->toDateTimeString(),
            ],
        );
    }

    /**
     * A post that ends in `failed` is a post that did not happen, and nothing was
     * watching the table. Reported from the model rather than from each job so
     * every path — property, other product, lelang, present and future — is
     * covered by one hook.
     */
    protected static function booted(): void
    {
        static::saved(function (self $post): void {
            if ($post->auction_id && ($post->wasChanged(['channel_results', 'processing_stage']) || $post->wasRecentlyCreated)) {
                $auction = Auction::withTrashed()->find($post->auction_id);
                if ($auction && (! $auction->canBePostedToSocialMedia() || $post->auction_review_fingerprint !== $auction->social_review_fingerprint)) {
                    // Do not rely on second-resolution updated_at comparisons for a late result.
                    Auction::withTrashed()->whereKey($auction->id)->update(['social_cleanup_status' => 'pending', 'social_cleanup_checked_at' => null]);
                    if (config('queue.default') !== 'sync') {
                        ReconcileAuctionSocialQueue::dispatch($post->auction_id)->afterCommit();
                    }
                }
            }
            if ($post->status !== self::STATUS_FAILED) {
                return;
            }

            // Another attempt is coming, or the caller reports this itself.
            if ($post->deferFailureReport) {
                return;
            }

            // Only on the transition into `failed`, not on every later touch.
            if (! $post->wasChanged('status') && ! $post->wasRecentlyCreated) {
                return;
            }

            $post->reportFailure();
        });
    }
}
