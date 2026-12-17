<?php

namespace App\Filament\Resources\BufferAccounts\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\BufferAccounts\BufferAccountResource;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Services\BufferCaptionBuilder;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use App\Services\BufferVideoReference;
use App\Services\Lelang\AuctionTestPosting;
use App\Services\SocialMediaPostMirror;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Bertahap test posting, async edition.
 *
 * Step 1 queues a GenerateBufferTestVideo job instead of running FFmpeg
 * inline. The PHP worker behind this page used to OOM-crash mid-build and
 * the reverse proxy returned 503 — pushing the work to the queue removes
 * that failure mode entirely.
 *
 * Test state now lives on the BufferAccount row (test_status,
 * test_property_id, test_video_s3_key, test_caption, test_error). Step 1
 * pins a property and flips status to "generating" up front; the job
 * replaces status with "ready" or "failed". Step 2 reads everything from
 * the record.
 *
 * A "Refresh Status" button gives the user a one-click way to re-pull the
 * record without manually reloading the page.
 */
class EditBufferAccount extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = BufferAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [ActionGroup::make([
            $this->postOtherProductAction(BufferAccount::PRODUCT_LELANG, 'promote_lelang'),
        ])->label('Tes & Post')->button()];
    }

    protected function handleRecordUpdate(\Illuminate\Database\Eloquent\Model $record, array $data): \Illuminate\Database\Eloquent\Model
    {
        if (! app()->environment('testing') || $record->getConnection()->getDatabaseName() !== ':memory:'
            || ! str_starts_with($record->name, 'Synthetic Buffer ')) {
            throw new \LogicException('Only a synthetic account in in-memory SQLite may be edited.');
        }

        return parent::handleRecordUpdate($record, $data);
    }

    protected function postOtherProductAction(string $kind, string $toggleColumn): Action
    {
        $label = 'Lelang';
        $isImageOnly = $kind === BufferAccount::PRODUCT_MASTER_CPNS;

        return Action::make('post_'.$kind)
            ->label("Post {$label} ke Buffer")
            ->icon('heroicon-o-paper-airplane')
            ->color('success')
            ->visible(fn () => ! $this->getRecord()->promote_loker_gianyar && (bool) $this->getRecord()->{$toggleColumn})
            ->requiresConfirmation()
            ->modalHeading('Post '.($isImageOnly ? 'gambar' : 'video')." {$label} ke Buffer?")
            ->modalDescription($kind === BufferAccount::PRODUCT_LELANG
                ? 'Pengiriman pertama memakai channel terpilih. Coba lagi hanya untuk channel yang ditolak Buffer; hasil yang belum pasti harus diperiksa di Buffer.'
                : 'Akan dikirim ke semua channel yang dipilih untuk akun ini.')
            ->action(function () use ($kind, $label, $isImageOnly) {
                /** @var BufferAccount $record */
                $record = $this->getRecord();

                if ($record->test_product_kind !== $kind) {
                    Notification::make()
                        ->danger()
                        ->title('Media belum siap')
                        ->body($isImageOnly
                            ? "Klik \"Tes — Pilih Gambar {$label}\" dulu."
                            : "Klik \"Tes — Generate {$label}\" dulu dan tunggu status \"ready\".")
                        ->send();

                    return;
                }

                // No mirror: there is no real property listing behind a promo
                // reel (the pinned property, if any, is only a photo source).
                $this->sendReadyVideoToBuffer(allowMirror: false);
            });
    }

    /**
     * Shared Step-2 posting logic for every "Post ke Buffer" button. Reads the
     * ready test slot (video + caption) off the record, batches all selected
     * channels into one Buffer request, mirrors to SocialMediaPost when
     * $allowMirror is true and a real property is pinned, and clears the test
     * state on full success.
     */
    protected function sendReadyVideoToBuffer(bool $allowMirror): void
    {
        /** @var BufferAccount $record */
        $record = $this->getRecord();
        if ($allowMirror || ! app()->environment('testing') || ! str_starts_with($record->name, 'Synthetic Buffer Test ')
            || $record->getConnection()->getDatabaseName() !== ':memory:'
            || $record->test_product_kind !== BufferAccount::PRODUCT_LELANG) {
            throw new \LogicException('Only the synthetic auction test slot may be sent.');
        }
        if ($record->fresh()->promote_loker_gianyar) {
            Notification::make()->warning()->title('Akun ini hanya untuk Loker Gianyar melalui jadwal otomatis')->send();

            return;
        }

        // Log entry so "nothing happens" is at least visible in the Laravel
        // log — previously the body could throw before any Notification fired
        // (e.g. S3 driver config) and the user saw a silent no-op.
        Log::info('postTestToBuffer: action fired', [
            'buffer_account_id' => $record->id,
            'test_status' => $record->test_status,
            'test_product_kind' => $record->test_product_kind,
            'test_video_s3_key' => $record->test_video_s3_key,
            'channel_ids' => $record->getSelectedChannelIds(),
        ]);

        $isImageOnly = $record->test_product_kind === BufferAccount::PRODUCT_MASTER_CPNS;
        $isAuction = $record->test_product_kind === BufferAccount::PRODUCT_LELANG;

        if ($isAuction) {
            $auction = $record->test_auction_id
                ? Auction::find($record->test_auction_id)
                : null;

            if (! $auction || ! $auction->canBePostedToSocialMedia()) {
                $record->fill([
                    'test_status' => BufferAccount::TEST_STATUS_FAILED,
                    'test_error' => $auction
                        ? $auction->socialPostingBlockReason()
                        : 'Lot lelang untuk video tes ini tidak ditemukan.',
                ])->save();

                Notification::make()
                    ->danger()
                    ->title('Lot tidak boleh diposting')
                    ->body($record->test_error)
                    ->send();

                return;
            }
        }

        $mediaReady = $isImageOnly ? filled($record->test_image_url) : filled($record->test_video_s3_key);
        if ($record->test_status !== BufferAccount::TEST_STATUS_READY || ! $mediaReady) {
            Notification::make()
                ->danger()
                ->title($isImageOnly ? 'Gambar belum siap' : 'Video belum siap')
                ->body($isImageOnly
                    ? 'Pilih gambar dulu.'
                    : 'Generate video dulu dan tunggu sampai status "ready".')
                ->send();

            return;
        }

        $channelIds = $record->getSelectedChannelIds();
        if (empty($channelIds)) {
            Notification::make()
                ->danger()
                ->title('Belum ada channel dipilih')
                ->body('Pilih minimal satu channel di section "Channel Buffer".')
                ->send();

            return;
        }

        // Use the unsigned public URL — PropertyVideoBuilder uploads with
        // 'public' ACL specifically so Buffer can fetch the file without auth.
        // Pre-signed URLs broke Buffer because AWS S3 signs the URL
        // method-bound (typically GET), and Buffer's fetcher does a HEAD first
        // → signature mismatch → 403.
        $mediaUrl = $isImageOnly
            ? $record->test_image_url
            : BufferVideoReference::publicUrl($record->test_video_s3_key);
        Log::info('postTestToBuffer: built media URL', [
            'buffer_account_id' => $record->id,
            'media_url' => $mediaUrl,
            'media_type' => $isImageOnly ? 'image' : 'video',
        ]);

        $buffer = app(BufferService::class);
        $caption = $record->test_caption ?? 'Test post';

        // Resolve channel_id → service so we can attach the right
        // service-specific metadata per channel. Instagram/Facebook reject
        // createPost without `metadata.{service}.type`.
        $serviceByChannel = $buffer->resolveChannelServices($record);
        // A pinned property only carries a location tag for real listings;
        // for promo reels we skip the mirror entirely, so don't tag either.
        $locationTag = ($allowMirror && $record->testProperty)
            ? BufferCaptionBuilder::kabupatenLabel($record->testProperty)
            : null;

        // Batch all channels into one HTTP request via aliased GraphQL
        // mutations — Buffer's rate limit counts the request, not each
        // operation, so this is 1 API call regardless of channel count.
        $posts = array_map(
            fn ($channelId) => array_filter([
                'channelId' => $channelId,
                'text' => $caption,
                'videoUrl' => $isImageOnly ? null : $mediaUrl,
                'imageUrl' => $isImageOnly ? $mediaUrl : null,
                'now' => true,
                'channelService' => $serviceByChannel[$channelId] ?? null,
                'locationTag' => $locationTag,
            ], fn ($value) => $value !== null),
            $channelIds,
        );
        try {
            $results = $isAuction
                ? app(AuctionTestPosting::class)->send($record, $posts)
                : $buffer->createPostBatch($record, $posts);
        } catch (\Throwable $e) {
            Log::error('postTestToBuffer: createPostBatch failed', [
                'buffer_account_id' => $record->id,
                'media_url' => $mediaUrl,
                'error' => $isAuction ? $e::class : $e->getMessage(),
            ]);
            Notification::make()
                ->danger()
                ->title('Post ke Buffer gagal')
                ->body($isAuction && ! ($e instanceof \DomainException || $e instanceof \App\Exceptions\AuctionPostingNotApproved)
                    ? 'Periksa status tes dan riwayat Buffer sebelum mencoba lagi.'
                    : $e->getMessage())
                ->persistent()
                ->send();

            return;
        }

        $successes = [];
        $failures = [];
        $unconfirmed = [];
        foreach ($results as $r) {
            if ($r['postId'] !== null) {
                $successes[] = "{$r['channelId']} → {$r['postId']}";
            } else {
                if (in_array($r['submissionState'] ?? null, ['submitting', 'unknown'], true)) {
                    $unconfirmed[] = $r['channelId'];
                }
                Log::warning('postTestToBuffer: createPost failed', [
                    'buffer_account_id' => $record->id,
                    'channel_id' => $r['channelId'],
                    'media_url' => $mediaUrl,
                    'error' => $r['error'],
                ]);
                $failures[] = "{$r['channelId']}: ".$r['error'];
            }
        }

        Log::info('postTestToBuffer: action complete', [
            'buffer_account_id' => $record->id,
            'successes' => count($successes),
            'failures' => count($failures),
        ]);

        // Mirror successful channels into a SocialMediaPost row so the Social
        // Media Manager dashboard reflects the Buffer post. Skipped for promo
        // reels — there is no real listing behind them.
        if ($allowMirror && ! $isAuction && ! empty($successes) && $record->testProperty) {
            app(SocialMediaPostMirror::class)->mirror(
                $record->testProperty,
                $record,
                $results,
                $serviceByChannel,
            );
        }

        if ($unconfirmed !== []) {
            Notification::make()->warning()
                ->title('Hasil posting belum pasti')
                ->body('Periksa channel berikut di Buffer; channel ini tidak akan dikirim ulang: '.implode(', ', $unconfirmed).".\n".implode("\n", $failures))
                ->persistent()
                ->send();
        } elseif (! empty($successes) && empty($failures)) {
            Notification::make()
                ->success()
                ->title('Posted ke Buffer')
                ->body(implode("\n", $successes))
                ->send();
            if (! $isAuction) {
                $record->clearTestState();
            }
        } elseif (! empty($successes)) {
            Notification::make()
                ->warning()
                ->title('Sebagian channel berhasil')
                ->body("OK:\n".implode("\n", $successes)."\n\nGagal:\n".implode("\n", $failures))
                ->send();
        } else {
            Notification::make()
                ->danger()
                ->title('Post ke Buffer gagal')
                ->body(implode("\n", $failures))
                ->send();
        }
    }

}
