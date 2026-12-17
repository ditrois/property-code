<?php

namespace App\Services\Lelang;

use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\BuildSafe\FixtureBufferTransport as BufferService;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** A test render can be submitted once per destination unless Buffer explicitly rejects it. */
class AuctionTestPosting
{
    public function __construct(private AuctionSocialApproval $approval, private BufferService $buffer) {}

    public function send(BufferAccount $snapshot, array $posts): array
    {
        $lock = Cache::lock('auction-manual-test-account:'.$snapshot->id, 660);
        if (! $lock->get()) {
            throw new DomainException('Tes posting akun ini masih diproses. Tunggu hasilnya.');
        }

        try {
            $key = $this->key($snapshot);

            return $this->approval->publish((int) $snapshot->test_auction_id, function () use ($snapshot, $posts, $key) {
                $account = BufferAccount::findOrFail($snapshot->id);
                $channels = array_values(array_unique(array_column($posts, 'channelId')));
                if ($channels === [] || ! $account->is_active || ! $account->promote_lelang || $account->promote_loker_gianyar
                    || $account->test_status !== BufferAccount::TEST_STATUS_READY
                    || $account->test_product_kind !== BufferAccount::PRODUCT_LELANG
                    || $this->key($account) !== $key || $account->test_caption !== $snapshot->test_caption
                    || $account->test_auction_review_fingerprint !== $snapshot->test_auction_review_fingerprint
                    || ! $this->sameChannels($channels, $account->getSelectedChannelIds())) {
                    throw new DomainException('Akun atau video tes telah berubah. Muat ulang dan periksa sebelum posting.');
                }

                $history = BufferPost::query()->where('buffer_account_id', $account->id)
                    ->where('auction_id', $account->test_auction_id);
                $row = (clone $history)->where('manual_auction_test_key', $key)->first();
                $results = $row?->channel_results
                    ?? array_map(fn (string $id): array => $this->result($id, 'pending'), $channels);

                if (! $this->sameChannels($channels, array_column($results, 'channelId'))) {
                    throw new DomainException('Channel sudah berubah sejak pengiriman pertama. Pulihkan pilihan semula untuk mengulang channel yang gagal.');
                }
                if (! $row) {
                    // Older partial sends have no render key. Do not re-send a
                    // slot if its existing history may already contain a post.
                    $legacy = (clone $history)->whereNull('manual_auction_test_key')
                        ->whereNull('video_s3_key')->where('other_product_kind', BufferAccount::PRODUCT_LELANG)
                        ->where('auction_review_fingerprint', $account->test_auction_review_fingerprint)
                        ->when($account->test_started_at, fn ($query, $started) => $query->where('posted_at', '>=', $started))
                        ->exists();
                    if ($legacy) {
                        throw new DomainException('Pengiriman sebelumnya belum dapat dipastikan. Periksa riwayat Buffer sebelum mengirim ulang.');
                    }
                }

                $retry = [];
                foreach ($results as &$result) {
                    if (in_array($result['submissionState'] ?? null, ['pending', 'rejected'], true)) {
                        $retry[] = $result['channelId'];
                        $result = $this->result($result['channelId'], 'submitting');
                    }
                }
                unset($result);

                if ($retry === []) {
                    return $results;
                }
                $unknown = (clone $history)->where('manual_auction_test_key', '!=', $key)->pluck('channel_results')
                    ->flatten(1)->contains(fn (array $result): bool => in_array($result['channelId'], $retry, true)
                        && in_array($result['submissionState'] ?? null, ['submitting', 'unknown'], true));
                if ($unknown) {
                    throw new DomainException('Pengiriman sebelumnya belum dapat dipastikan. Periksa riwayat Buffer sebelum mengirim ulang.');
                }

                if (! $row) {
                    $row = new BufferPost([
                        'buffer_account_id' => $account->id,
                        'auction_id' => $account->test_auction_id,
                        'auction_review_fingerprint' => $account->test_auction_review_fingerprint,
                        'other_product_kind' => BufferAccount::PRODUCT_LELANG,
                        'video_s3_key' => $account->test_video_s3_key,
                        'status' => BufferPost::STATUS_HELD,
                    ]);
                    $row->forceFill(['manual_auction_test_key' => $key]);
                }
                // Commit the claim before the remote call. A crash after this
                // save leaves these destinations held, never eligible for retry.
                $row->fill(['processing_stage' => 'buffer_api', 'channel_results' => $results])->save();

                $batch = array_values(array_filter($posts, fn (array $post): bool => in_array($post['channelId'], $retry, true)));
                try {
                    $response = $this->buffer->createPostBatch($account, $batch, manualAuctionTest: true);
                } catch (Throwable) {
                    $response = []; // A missing response is not a rejection.
                }
                foreach ($results as &$result) {
                    if (! in_array($result['channelId'], $retry, true)) {
                        continue;
                    }
                    $matches = array_values(array_filter($response, fn ($entry): bool => is_array($entry)
                        && ($entry['channelId'] ?? null) === $result['channelId']));
                    $entry = count($matches) === 1 ? $matches[0] : [];
                    $id = $entry['postId'] ?? null;
                    $result = is_string($id) && trim($id) !== ''
                        ? $this->result($result['channelId'], 'posted', $id)
                        : (($entry['confirmedFailure'] ?? false) === true && $id === null
                            ? $this->result($result['channelId'], 'rejected', error: $entry['error'] ?? 'Ditolak Buffer.')
                            : $this->result($result['channelId'], 'unknown'));
                }
                unset($result);

                DB::transaction(function () use ($row, $results, $key, $account) {
                    $accepted = collect($results)->where('submissionState', 'posted')->count();
                    $row->fill([
                        'channel_results' => $results,
                        'status' => $accepted ? BufferPost::STATUS_POSTED : BufferPost::STATUS_HELD,
                        'posted_at' => $accepted ? ($row->posted_at ?? now()) : null,
                        'processing_stage' => 'manual_auction_test',
                    ])->save();

                    if ($accepted === count($results)) {
                        $current = BufferAccount::lockForUpdate()->find($account->id);
                        if ($current && $current->test_status === BufferAccount::TEST_STATUS_READY
                            && $current->test_product_kind === BufferAccount::PRODUCT_LELANG && $this->key($current) === $key) {
                            $current->clearTestState();
                        }
                    }
                });

                return $results;
            }, $snapshot->test_auction_review_fingerprint);
        } finally {
            $lock->release();
        }
    }

    private function key(BufferAccount $account): string
    {
        // The renderer generates a unique object key for each new video.
        return hash('sha256', json_encode([
            $account->id,
            $account->test_auction_id,
            $account->test_video_s3_key,
        ], JSON_THROW_ON_ERROR));
    }

    private function sameChannels(array $left, array $right): bool
    {
        sort($left, SORT_STRING);
        sort($right, SORT_STRING);

        return $left === array_values(array_unique($right));
    }

    private function result(string $channel, string $state, ?string $id = null, ?string $error = null): array
    {
        return [
            'channelId' => $channel,
            'postId' => $id,
            'error' => $error ?? (in_array($state, ['submitting', 'unknown'], true) ? 'Hasil belum pasti; periksa Buffer. Tidak akan dikirim ulang.' : null),
            'submissionState' => $state,
        ];
    }
}
