<?php

namespace App\Support;

use App\Contracts\MediaDiskPreparation;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Public and private media roles; the original s3 disk stays available for recovery. */
class MediaStorage
{
    public static function writesPaused(): bool
    {
        return (bool) config('media.writes_paused', false) || Cache::get('media:migration:draining', false);
    }

    public static function diskName(string $visibility = 'public'): string
    {
        if (! in_array($visibility, ['public', 'private'], true)) {
            throw new InvalidArgumentException('Unknown media visibility.');
        }

        self::configureR2Disks();

        return (string) config('media.'.$visibility.'_disk', 's3');
    }

    public static function disk(string $visibility = 'public'): FilesystemAdapter
    {
        return Storage::disk(self::diskName($visibility));
    }

    public static function isPrivateKey(string $key): bool
    {
        foreach (config('media.private_prefixes', []) as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** Convert only our own absolute media URLs; never reinterpret another host's key. */
    public static function ownedKey(string $reference): ?string
    {
        $relative = str_starts_with($reference, '/');
        if (! str_contains($reference, '://') && ! $relative) {
            return preg_match('~(?:^|/)\.\.(?:/|$)|[\x00-\x1f]~', $reference) ? null : $reference;
        }
        $parts = parse_url($reference);
        if (! is_array($parts) || (! $relative && ! in_array($parts['scheme'] ?? '', ['http', 'https'], true))
            || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $baseUrls = [];
        foreach (config('media.legacy_url_bases', []) as $legacy) {
            $base = is_string($legacy) ? parse_url($legacy) : false;
            if (is_array($base) && in_array($base['scheme'] ?? '', ['http', 'https'], true) && ! empty($base['host'])
                && ! isset($base['user']) && ! isset($base['pass']) && ! isset($base['query']) && ! isset($base['fragment'])) {
                $baseUrls[] = $legacy;
            }
        }
        $diskNames = array_unique(['s3', 'r2_public', 'r2_private', (string) config('media.public_disk', 's3'), (string) config('media.private_disk', 's3')]);
        foreach ($diskNames as $name) {
            $settings = config('filesystems.disks.'.$name, []);
            if (! ($settings['driver'] ?? null) || (empty($settings['bucket']) && empty($settings['url']))) {
                continue;
            }
            $probe = '__media_url_base__.jpg';
            $baseUrls[] = substr(Storage::disk($name)->url($probe), 0, -strlen($probe));
            if (! empty($settings['url'])) {
                $baseUrls[] = rtrim($settings['url'], '/').'/';
            }
        }
        $baseUrls = array_values(array_unique($baseUrls));
        // A bucket-specific legacy base must win over the same host's root.
        usort($baseUrls, fn ($a, $b) => strlen((string) parse_url($b, PHP_URL_PATH)) <=> strlen((string) parse_url($a, PHP_URL_PATH)));
        foreach ($baseUrls as $baseUrl) {
            $base = parse_url($baseUrl);
            if (! is_array($base) || (isset($base['scheme']) && ! in_array($base['scheme'], ['http', 'https'], true))
                || isset($base['user']) || isset($base['pass']) || isset($base['query']) || isset($base['fragment'])
                || strcasecmp($parts['host'] ?? '', $base['host'] ?? '') !== 0
                || ($parts['port'] ?? null) !== ($base['port'] ?? null)) {
                continue;
            }
            $prefix = rtrim($base['path'] ?? '', '/').'/';
            $path = $parts['path'] ?? '';
            if (! str_starts_with($path, $prefix)) {
                continue;
            }
            // rawurldecode preserves literal '+' in preserved upload filenames.
            $key = rawurldecode(substr($path, strlen($prefix)));
            if ($key !== '' && ! preg_match('~(?:^|/)\.\.(?:/|$)|[\x00-\x1f]~', $key)) {
                return $key;
            }
        }

        return null;
    }

    public static function url(?string $reference): string
    {
        if (! $reference) {
            return '';
        }
        $key = self::ownedKey($reference);
        if ($key === null) {
            return $reference;
        }

        if (self::isPrivateKey($key)) {
            return '';
        }
        // Encode the actual key exactly once, including literal '%' and '+'.
        // Laravel's configured public URL concatenation does not encode keys.
        $probe = '__media_url_base__.jpg';
        $base = substr(self::disk()->url($probe), 0, -strlen($probe));

        return $base.implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    /** Prepare operating disks if the private runtime is installed. */
    public static function configureR2Disks(): void
    {
        if (app()->bound(MediaDiskPreparation::class)) {
            app(MediaDiskPreparation::class)->prepare();
        }
    }

    public static function isR2Endpoint(string $endpoint): bool
    {
        $host = parse_url($endpoint, PHP_URL_HOST);

        return is_string($host) && str_ends_with($host, '.r2.cloudflarestorage.com');
    }
}
