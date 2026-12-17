<?php

namespace App\Services;

use App\Jobs\MirrorAuctionPhotos;
use App\Models\Auction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Shared upsert logic for both sync entry paths:
 *   - SyncAuctionsJob (direct egress: the app fetches auction.fixture.invalid itself)
 *   - LelangIngestController (a fetcher on an Indonesian IP pushes raw items in)
 *
 * Both hand over raw upstream items; the mapping and the ownership rules are
 * identical either way.
 *
 * Ownership is the whole point of this class now that lots can also be entered
 * by hand. Every rule below exists to keep the sync inside its own lane:
 *
 *   - A row is matched by `external_id`, which is unique, so upstream can never
 *     create a duplicate of a lot this app already holds.
 *   - A matched row is only overwritten when `source` is auction.fixture.invalid. A manual
 *     row — including one an admin took over by editing it — is reported as
 *     skipped and left exactly as it is.
 *   - Reconciliation only ever considers rows the sync owns, so a hand-entered
 *     lot is never "missing from upstream".
 */
class AuctionSyncService
{
    public function __construct(
        protected LelangGoIdService $mapper,
        protected LelangPhotoMirror $photoMirror,
    ) {}

    /**
     * Upsert one raw auction.fixture.invalid item.
     *
     * @return array{operation: 'created'|'updated'|'skipped_detached'|'failed', external_id: ?string, error: ?string}
     */
    public function upsertOne(array $rawItem): array
    {
        $suppliedPhotos = is_array($rawItem['_photo_payloads'] ?? null)
            ? $rawItem['_photo_payloads']
            : [];
        unset($rawItem['_photo_payloads']);

        try {
            $attrs = $this->mapper->mapToAuctionAttributes($rawItem);
        } catch (\Throwable $e) {
            return ['operation' => 'failed', 'external_id' => null, 'error' => $e->getMessage()];
        }

        // A source lot that contains photos must never become a blank production
        // record. The app cannot safely render auction.fixture.invalid hotlinks, so every
        // source photo must first have a durable mirror. This also protects the
        // staged-ingest route: unlike the Indonesian PHP fetcher, it cannot
        // download and mirror raw source URLs itself.
        $sourcePhotoUrls = $this->mapper->photoUrlsFromPayload($rawItem);

        if ($suppliedPhotos !== []) {
            $mirroredBySource = [];

            foreach ($suppliedPhotos as $photo) {
                if (! is_array($photo)) {
                    continue;
                }

                $url = $photo['url'] ?? null;
                $encoded = $photo['base64'] ?? null;
                if (! is_string($url) || ! is_string($encoded)) {
                    continue;
                }

                $bytes = base64_decode($encoded, true);
                if (! is_string($bytes) || $bytes === '') {
                    continue;
                }

                $mirrored = $this->photoMirror->mirrorBytes(
                    $url,
                    $bytes,
                    is_string($photo['content_type'] ?? null) ? $photo['content_type'] : null,
                );

                if (is_string($mirrored) && $mirrored !== '') {
                    $mirroredBySource[$url] = $mirrored;
                }
            }

            if ($mirroredBySource !== []) {
                $attrs['photos'] = array_map(
                    fn ($url) => is_string($url) ? ($mirroredBySource[$url] ?? $url) : $url,
                    is_array($attrs['photos'] ?? null) ? $attrs['photos'] : [],
                );
            }
        }

        // Matched on external_id regardless of source: it is unique, so ignoring
        // manual rows here would mean trying to insert a duplicate of one.
        $existing = Auction::query()->where('external_id', $attrs['external_id'])->first();

        if ($existing && ! $existing->isFromUpstream()) {
            // An admin owns this lot now. Overwriting it would undo their edit
            // on every run, which is the failure the source column prevents.
            return ['operation' => 'skipped_detached', 'external_id' => $attrs['external_id'], 'error' => null];
        }

        if ($existing) {
            [$attrs['photos'], $unmirrored] = $this->resolvePhotos(
                is_array($attrs['photos'] ?? null) ? $attrs['photos'] : [],
                is_array($existing->photos) ? $existing->photos : [],
            );

            if ($this->hasUnmirroredSourcePhotos($sourcePhotoUrls, $attrs['photos'])) {
                return $this->mediaMirrorFailure($attrs['external_id'], count($sourcePhotoUrls), $existing->id);
            }

            $existing->fill($attrs + [
                'last_synced_at' => now(),
                'source' => Auction::SOURCE_UPSTREAM,
            ]);
            $existing->status = Auction::STATUS_ACTIVE;
            $existing->save();

            $this->queueRetryForUnmirrored($existing, $unmirrored);

            return ['operation' => 'updated', 'external_id' => $attrs['external_id'], 'error' => null];
        }

        [$attrs['photos'], $unmirrored] = $this->resolvePhotos(
            is_array($attrs['photos'] ?? null) ? $attrs['photos'] : [],
            [],
        );

        if ($this->hasUnmirroredSourcePhotos($sourcePhotoUrls, $attrs['photos'])) {
            return $this->mediaMirrorFailure($attrs['external_id'], count($sourcePhotoUrls));
        }

        $created = Auction::create($attrs + [
            'last_synced_at' => now(),
            'status' => Auction::STATUS_ACTIVE,
            'source' => Auction::SOURCE_UPSTREAM,
        ]);

        $this->queueRetryForUnmirrored($created, $unmirrored);

        return ['operation' => 'created', 'external_id' => $attrs['external_id'], 'error' => null];
    }

    /**
     * @param  array<int, string>  $sourcePhotoUrls
     * @param  array<int, string>  $storedPhotos
     */
    protected function hasUnmirroredSourcePhotos(array $sourcePhotoUrls, array $storedPhotos): bool
    {
        return $sourcePhotoUrls !== [] && $storedPhotos === [];
    }

    /** @return array{operation: 'failed', external_id: string, error: string} */
    protected function mediaMirrorFailure(string $externalId, int $sourcePhotoCount, ?int $auctionId = null): array
    {
        $error = sprintf(
            'Upstream listed %d photo(s), but none could be mirrored to durable storage; the auction was left unchanged.',
            $sourcePhotoCount,
        );

        Log::warning('auction.photos_rejected_without_mirror', [
            'auction_id' => $auctionId,
            'external_id' => $externalId,
            'source_photo_count' => $sourcePhotoCount,
        ]);

        return ['operation' => 'failed', 'external_id' => $externalId, 'error' => $error];
    }

    /**
     * The photo URLs to store, and the ones that still need mirroring.
     *
     * A stored photo is never an upstream hotlink. Production cannot reach
     * auction.fixture.invalid — that is the entire reason these are mirrored — so a hotlink in
     * this column is a listing that cannot render a video. Anything that fails to
     * mirror is left out and retried rather than written through.
     *
     * Already-mirrored URLs are kept as they are, which also means the ordinary
     * nightly sync does almost no work: only genuinely new photos are fetched.
     *
     * When no S3 disk is configured at all — local machines, CI — there is nothing
     * to mirror to, so the incoming URLs are stored unchanged. Production always has
     * one, which is where this rule has to hold.
     *
     * @param  array<int, string>  $incoming
     * @param  array<int, string>  $existing
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    protected function resolvePhotos(array $incoming, array $existing): array
    {
        $preferred = $this->photoMirror->preferMirrored($incoming, $existing);

        if (! $this->photoMirror->isEnabled() || ! config('lelang.mirror_on_sync', true)) {
            return [$preferred, []];
        }

        $result = $this->photoMirror->mirrorAll($preferred);

        return [$result['photos'], $result['unmirrored']];
    }

    /**
     * @param  array<int, string>  $unmirrored
     */
    protected function queueRetryForUnmirrored(Auction $auction, array $unmirrored): void
    {
        if ($unmirrored === []) {
            return;
        }

        Log::warning('auction.photos_unmirrored', [
            'auction_id' => $auction->id,
            'count' => count($unmirrored),
        ]);

        try {
            MirrorAuctionPhotos::dispatch($auction->id);
        } catch (\Throwable $e) {
            // On the sync queue driver this runs inline, and a photo that will not
            // download is not a reason to fail the sync that found it.
            Log::warning('auction.mirror_dispatch_failed', [
                'auction_id' => $auction->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{created: int, updated: int, skipped_detached: int, failed: int, seen_external_ids: list<string>, errors: list<array{external_id: ?string, error: string}>}
     */
    public function upsertBatch(array $rawItems): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped_detached' => 0, 'failed' => 0];
        $seen = [];
        $errors = [];

        foreach ($rawItems as $item) {
            $result = $this->upsertOne($item);
            $counts[$result['operation']]++;

            if ($result['external_id']) {
                // Detached rows count as seen: upstream still lists them, so
                // reconciliation must not treat them as gone.
                $seen[] = $result['external_id'];
            }

            if ($result['operation'] === 'failed') {
                $errors[] = [
                    'external_id' => $result['external_id'],
                    'error' => $result['error'] ?? 'unknown',
                ];
            }
        }

        return $counts + [
            'seen_external_ids' => $seen,
            'errors' => $errors,
        ];
    }

    /**
     * End sync-owned lots that upstream no longer lists.
     *
     * Callers MUST NOT call this after a failed fetch. An empty seen-list from a
     * failed run is indistinguishable from "upstream returned nothing", and
     * acting on it is how the previous implementation quietly ended lots. Both
     * callers now skip reconciliation entirely when the fetch threw.
     *
     * @param  array<int, string>  $seenExternalIds
     */
    public function markEndedExcept(array $seenExternalIds): int
    {
        return DB::transaction(function () use ($seenExternalIds) {
            return Auction::query()
                ->fromUpstream()
                ->where('status', Auction::STATUS_ACTIVE)
                ->when($seenExternalIds !== [], fn ($q) => $q->whereNotIn('external_id', $seenExternalIds))
                ->where(function ($q) {
                    $q->whereNull('tanggal_lelang')
                        ->orWhere('tanggal_lelang', '<', now());
                })
                ->update(['status' => Auction::STATUS_ENDED]);
        });
    }
}
