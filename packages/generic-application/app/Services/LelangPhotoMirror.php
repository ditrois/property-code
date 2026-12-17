<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Download a auction.fixture.invalid photo and store it on our S3 bucket.
 *
 * Used by the fetch-and-push command on the Indonesian fetcher machine
 * before posting items to prod — because the Laravel Cloud egress can't
 * reach file.auction.fixture.invalid but it can reach S3 fine. Mirroring also gives
 * us durable copies of the photos we surface in the dashboard.
 *
 * Idempotent: derives a stable S3 key from the upstream path, skips
 * upload if the object already exists.
 */
class LelangPhotoMirror
{
    public function isEnabled(): bool
    {
        if (! (bool) config('lelang.mirror_photos_to_s3', false)) {
            return false;
        }
        $disk = (string) config('lelang.mirror_s3_disk', 's3');

        return $this->diskConfigured($disk);
    }

    /**
     * Mirror one photo. Returns the public S3 URL on success, null on any
     * failure (caller is expected to fall back to the upstream URL).
     */
    public function mirror(string $absoluteUpstreamUrl): ?string
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $key = $this->keyForUrl($absoluteUpstreamUrl);
        if ($key === null) {
            return null;
        }

        $disk = $this->disk();
        if ($disk === null) {
            return null;
        }

        try {
            if ($disk->exists($key)) {
                return $disk->url($key);
            }
        } catch (\Throwable $e) {
            // Storage check failed (auth, network, etc.) — try the upload
            // anyway; worst case it errors out and we fall back.
        }

        try {
            $response = Http::timeout(5)
                ->retry(0, 1000, throw: false)
                ->withHeaders([
                    'User-Agent' => (string) config('lelang.user_agent', 'Mozilla/5.0'),
                    'Referer' => (string) config('lelang.referer', 'https://auction.fixture.invalid/'),
                ])
                ->get($absoluteUpstreamUrl);

            if ($response->failed()) {
                Log::warning('LelangPhotoMirror: upstream HTTP failure', [
                    'url' => $absoluteUpstreamUrl,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $body = $response->body();
            if ($body === '') {
                return null;
            }

            $contentType = $response->header('Content-Type') ?: 'application/octet-stream';

            $disk->put($key, $body, [
                'visibility' => 'public',
                'ContentType' => $contentType,
            ]);

            return $disk->url($key);
        } catch (\Throwable $e) {
            Log::warning('LelangPhotoMirror: mirror failed', [
                'url' => $absoluteUpstreamUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Store photo bytes fetched by the trusted ingest runner.
     *
     * Laravel Cloud cannot reach file.auction.fixture.invalid, while the Indonesian
     * self-hosted runner can. The staged ingest therefore carries the bytes for
     * source photos and production writes them to the same deterministic S3 key.
     */
    public function mirrorBytes(string $absoluteUpstreamUrl, string $bytes, ?string $contentType = null): ?string
    {
        if (! $this->isEnabled() || $bytes === '') {
            return null;
        }

        $key = $this->keyForUrl($absoluteUpstreamUrl);
        $disk = $this->disk();

        if ($key === null || $disk === null) {
            return null;
        }

        try {
            if (! $disk->exists($key)) {
                $disk->put($key, $bytes, [
                    'visibility' => 'public',
                    'ContentType' => $contentType ?: 'application/octet-stream',
                ]);
            }

            return $disk->url($key);
        } catch (\Throwable $e) {
            Log::warning('LelangPhotoMirror: supplied-byte mirror failed', [
                'url' => $absoluteUpstreamUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * The S3 object key an upstream photo URL mirrors to.
     *
     * Public because the sync needs it to recognise a photo it has already
     * mirrored: keyForUrl('…/uploads/photo_barang/2026/07/06/img-7784-x.jpg')
     * is exactly the object path of the stored S3 URL, so the two can be matched.
     */
    public function keyForUrl(string $absoluteUrl): ?string
    {
        $parts = parse_url($absoluteUrl);
        if (! is_array($parts) || ! isset($parts['path'])) {
            return null;
        }

        // Strip the /lelang/ or /uploads/ prefix so the S3 layout is clean.
        $path = $parts['path'];
        foreach (['/lelang/', '/uploads/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
                break;
            }
        }

        $prefix = trim((string) config('lelang.mirror_s3_prefix', 'auction-photos'), '/');

        return $prefix.'/'.ltrim($path, '/');
    }

    /**
     * Keep photos already mirrored to S3 when the incoming list hotlinks them.
     *
     * A re-sync carries whatever URLs the fetch produced. When that fetch ran with
     * mirroring off or failing, its photos are upstream hotlinks, and filling them
     * over a row that already had S3 URLs silently downgrades it — which is what
     * happened on 2026-08-14, taking 162 of 172 lots back to file.auction.fixture.invalid and
     * breaking video generation with cURL 28, because Laravel Cloud cannot reach
     * auction.fixture.invalid at all.
     *
     * Matched per photo by object key rather than wholesale, so a lot that genuinely
     * gained or lost a photo upstream still updates.
     *
     * @param  array<int, string>  $incoming
     * @param  array<int, string>  $existing
     * @return array<int, string>
     */
    public function preferMirrored(array $incoming, array $existing): array
    {
        $mirroredByKey = [];

        foreach ($existing as $url) {
            if (! is_string($url) || $this->isUpstreamUrl($url)) {
                continue;
            }

            $path = ltrim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');

            if ($path !== '') {
                $mirroredByKey[$path] = $url;
            }
        }

        if ($mirroredByKey === []) {
            return $incoming;
        }

        return array_map(function ($url) use ($mirroredByKey) {
            if (! is_string($url) || ! $this->isUpstreamUrl($url)) {
                return $url;
            }

            $key = $this->keyForUrl($url);

            return $key !== null && isset($mirroredByKey[$key]) ? $mirroredByKey[$key] : $url;
        }, $incoming);
    }

    /**
     * Mirror every upstream URL that is not already on our own storage.
     *
     * Returns only the URLs that are safe to publish — already-mirrored ones
     * untouched, newly mirrored ones rewritten — plus whatever could not be
     * mirrored, so the caller can retry rather than store a hotlink.
     *
     * @param  array<int, string>  $urls
     * @return array{photos: array<int, string>, unmirrored: array<int, string>}
     */
    public function mirrorAll(array $urls): array
    {
        $photos = [];
        $unmirrored = [];

        foreach ($urls as $url) {
            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            $url = trim($url);

            if (! $this->isUpstreamUrl($url)) {
                $photos[] = $url;

                continue;
            }

            $mirrored = $this->mirror($url);

            if (is_string($mirrored) && $mirrored !== '') {
                $photos[] = $mirrored;
            } else {
                $unmirrored[] = $url;
            }
        }

        return [
            'photos' => array_values(array_unique($photos)),
            'unmirrored' => array_values(array_unique($unmirrored)),
        ];
    }

    /** Whether this URL still points at auction.fixture.invalid rather than our own storage. */
    public function isUpstreamUrl(string $url): bool
    {
        return str_contains(mb_strtolower((string) (parse_url($url, PHP_URL_HOST) ?? '')), 'auction.fixture.invalid');
    }

    protected function disk(): ?Filesystem
    {
        try {
            return Storage::disk((string) config('lelang.mirror_s3_disk', 's3'));
        } catch (\Throwable $e) {
            Log::warning('LelangPhotoMirror: storage disk unavailable', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function diskConfigured(string $diskName): bool
    {
        $key = sprintf('filesystems.disks.%s.bucket', $diskName);
        $bucket = config($key);

        return is_string($bucket) && $bucket !== '';
    }
}
