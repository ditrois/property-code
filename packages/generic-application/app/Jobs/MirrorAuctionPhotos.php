<?php

namespace App\Jobs;

use App\Models\Auction;
use App\Services\LelangGoIdService;
use App\Services\LelangPhotoMirror;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Recover the photos a sync could not mirror.
 *
 * The sync never stores an upstream hotlink — production cannot fetch one, so a
 * hotlinked photo is a listing that cannot render a video. A photo that fails to
 * mirror is therefore left out of `photos` entirely, which would lose it were it not
 * for this: the raw upstream payload stays in `source_payload`, and this job reads
 * the photo list back out of it and tries again.
 *
 * Best effort, and deliberately never throws. It is dispatched from inside the sync,
 * and on the `sync` queue driver that means it runs inline — an exception raised to
 * force a queue retry would take the whole sync down with it. Convergence is the
 * scheduled `lelang:mirror-photos` sweep instead, which is predictable and does not
 * couple a photo download to the success of a sync.
 */
class MirrorAuctionPhotos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $auctionId) {}

    public function handle(LelangPhotoMirror $mirror, LelangGoIdService $mapper): void
    {
        $auction = Auction::find($this->auctionId);

        if (! $auction || ! $mirror->isEnabled()) {
            return;
        }

        $stored = is_array($auction->photos) ? $auction->photos : [];
        $wanted = $mapper->photoUrlsFromPayload($auction->source_payload);

        if ($wanted === []) {
            return;
        }

        // Whatever the payload lists that is not already accounted for by a stored
        // mirror. Matching by object key, the same way preferMirrored does.
        $missing = [];

        foreach ($wanted as $url) {
            $key = $mirror->keyForUrl($url);
            $alreadyHave = $key !== null && array_filter(
                $stored,
                fn ($have) => is_string($have) && str_ends_with($have, $key),
            ) !== [];

            if (! $alreadyHave) {
                $missing[] = $url;
            }
        }

        if ($missing === []) {
            return;
        }

        $result = $mirror->mirrorAll($missing);

        if ($result['photos'] === []) {
            // Left for the scheduled sweep to pick up.
            Log::warning('auction.mirror_retry_failed', [
                'auction_id' => $auction->id,
                'missing' => count($missing),
            ]);

            return;
        }

        // Appended in payload order behind what is already stored, so a cover photo
        // that did mirror first stays first.
        $auction->update([
            'photos' => array_values(array_unique([...$stored, ...$result['photos']])),
        ]);

        Log::info('auction.mirror_retry_recovered', [
            'auction_id' => $auction->id,
            'recovered' => count($result['photos']),
            'still_missing' => count($result['unmirrored']),
        ]);

    }
}
