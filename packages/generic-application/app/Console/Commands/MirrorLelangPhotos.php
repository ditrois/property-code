<?php

namespace App\Console\Commands;

use App\Models\Auction;
use App\Services\LelangGoIdService;
use App\Services\LelangPhotoMirror;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Copies hotlinked lelang.go.id photos onto S3 and rewrites the stored URLs.
 *
 * Why this exists: lelang.go.id blocks the Laravel Cloud egress, so a photo
 * still pointing at file.lelang.go.id cannot be read from production at all.
 * The Buffer reel builder downloads the bytes, so every attempt on a hotlinked
 * lot dies with a cURL 28 timeout — the lot is effectively unpostable.
 *
 * `lelang:fetch-and-push` mirrors as it goes, so new lots arrive already on S3.
 * This command is for the ones stored before mirroring was switched on.
 *
 * MUST run from a machine that can reach file.lelang.go.id — the same
 * Indonesian-egress machine that runs the fetcher. On Laravel Cloud every
 * download times out and nothing is written.
 */
class MirrorLelangPhotos extends Command
{
    protected $signature = 'lelang:mirror-photos
                            {--dry-run : Report what would change without downloading or writing}
                            {--limit=0 : Stop after this many auctions (0 = all)}
                            {--auction= : Mirror one auction by id}';

    protected $description = 'Copy hotlinked lelang.go.id photos to S3 so production can read them';

    public function handle(LelangPhotoMirror $mirror, LelangGoIdService $mapper): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $mirror->isEnabled()) {
            $this->error('Photo mirroring is disabled or the S3 disk has no bucket configured.');
            $this->line('Set LELANG_MIRROR_PHOTOS_TO_S3=true and check the s3 disk credentials.');

            return self::FAILURE;
        }

        // Rows with photos to rewrite, and rows whose photos were left out because
        // they could not be mirrored — those are recoverable only from the payload.
        $query = Auction::query()
            ->where(fn ($q) => $q
                ->where(fn ($inner) => $inner->whereNotNull('photos')->where('photos', '!=', '[]'))
                ->orWhereNotNull('source_payload'))
            ->when($this->option('auction'), fn ($q) => $q->whereKey((int) $this->option('auction')))
            ->orderBy('id');

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $query->limit($limit);
        }

        $auctions = $query->get(['id', 'title', 'photos', 'source_payload']);

        $touched = 0;
        $mirrored = 0;
        $recovered = 0;
        $failed = 0;
        $alreadyOnS3 = 0;

        foreach ($auctions as $auction) {
            $photos = array_values(array_filter(
                (array) ($auction->photos ?? []),
                fn ($photo) => is_string($photo) && trim($photo) !== '',
            ));

            // Anything upstream lists that is not already held. Recovers photos the
            // sync dropped rather than store as a hotlink; nothing is re-downloaded,
            // because a stored mirror already ends with the key it would use.
            foreach ($mapper->photoUrlsFromPayload($auction->source_payload) as $fromPayload) {
                $key = $mirror->keyForUrl($fromPayload);
                $held = $key !== null && array_filter(
                    $photos,
                    fn ($have) => str_ends_with($have, $key),
                ) !== [];

                if (! $held && ! in_array($fromPayload, $photos, true)) {
                    $photos[] = $fromPayload;
                    $recovered++;
                }
            }

            $rewritten = [];
            $changed = false;

            foreach ($photos as $photo) {
                if (! $this->isUpstream($photo)) {
                    $alreadyOnS3++;
                    $rewritten[] = $photo;

                    continue;
                }

                if ($dryRun) {
                    $mirrored++;
                    $rewritten[] = $photo;

                    continue;
                }

                $s3Url = $mirror->mirror($photo);

                if ($s3Url === null) {
                    // Dropped, not kept. A hotlink production cannot fetch is worse
                    // than no photo: it produces a lot that looks postable and then
                    // fails at video generation. Left out, the lot is simply
                    // ineligible until a later run mirrors it — and the payload keeps
                    // the URL so a later run still can.
                    $failed++;
                    $changed = $changed || $this->isUpstream($photo);

                    continue;
                }

                $mirrored++;
                $changed = true;
                $rewritten[] = $s3Url;
            }

            if ($changed) {
                $auction->update(['photos' => $rewritten]);
                $touched++;
            }
        }

        $verb = $dryRun ? 'would mirror' : 'mirrored';
        $this->info(sprintf(
            '%d auction(s) scanned: %s %d photo(s), %d already on S3, %d recovered from payload, %d failed, %d row(s) updated.',
            $auctions->count(),
            $verb,
            $mirrored,
            $alreadyOnS3,
            $recovered,
            $failed,
            $touched,
        ));

        if ($failed > 0) {
            $this->warn('Photos that could not be downloaded were left out rather than stored as hotlinks, which production cannot fetch. They stay recoverable from source_payload — re-run once egress to file.lelang.go.id works. The mirror skips objects already on S3, so repeating is safe.');
        }

        if (! $dryRun) {
            Log::info('lelang.mirror_photos', [
                'scanned' => $auctions->count(),
                'mirrored' => $mirrored,
                'failed' => $failed,
                'updated' => $touched,
            ]);
        }

        return self::SUCCESS;
    }

    /**
     * A photo still pointing at lelang.go.id rather than our own storage.
     */
    private function isUpstream(string $photo): bool
    {
        return str_contains($photo, 'lelang.go.id');
    }
}
