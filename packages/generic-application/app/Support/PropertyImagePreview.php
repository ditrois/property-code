<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** Disposable display copies only; never overwrite, delete or crop source media. */
class PropertyImagePreview
{
    public const WIDTHS = [480, 640, 800, 1200, 1600];

    public const QUALITIES = [65, 70, 75, 80];

    public const MAX_SOURCE_BYTES = 12_000_000;

    public static function validPath(string $path): bool
    {
        return strlen($path) <= 512
            && preg_match('~^property/(photos|denah)/[a-zA-Z0-9_-]+\.(jpe?g|png|webp)$~iD', $path) === 1;
    }

    public static function url(?string $path, int $width = 800, int $quality = 75): string
    {
        if (! $path || filter_var(env('CF_IMAGE_RESIZE', false), FILTER_VALIDATE_BOOLEAN)) {
            return property_image_url($path, $width, $quality);
        }
        $key = MediaStorage::ownedKey($path) ?? $path;
        if (! self::validPath($key)) {
            return property_image_url($path, $width, $quality);
        }
        $width = collect(self::WIDTHS)->first(fn ($value) => $value >= $width) ?? 1600;
        $quality = collect(self::QUALITIES)->first(fn ($value) => $value >= $quality) ?? 80;

        return url(URL::signedRoute('property-image-preview', compact('width', 'quality') + ['path' => $key], absolute: false));
    }

    public function variant(string $path, int $width, int $quality): ?string
    {
        $disk = media_disk();
        $key = 'property/previews/v1/'.hash('sha256', $path.':'.$width.':'.$quality).'.webp';
        if ($disk->exists($key)) {
            return $key;
        }
        if (! function_exists('imagewebp') || ! function_exists('exif_read_data')) {
            return null;
        }

        // Concurrent cold requests must not decode the same large photo twice.
        $lock = Cache::lock('property-preview:'.hash('sha256', $key), 60);
        if (! $lock->get()) {
            return null;
        }
        try {
            if ($disk->exists($key)) {
                return $key;
            }
            $stream = $disk->readStream($path);
            if (! is_resource($stream)) {
                return null;
            }
            try {
                $bytes = stream_get_contents($stream, self::MAX_SOURCE_BYTES + 1);
            } finally {
                fclose($stream);
            }
            if ($bytes === false || strlen($bytes) > self::MAX_SOURCE_BYTES) {
                return null;
            }
            $webp = $this->resize($bytes, $width, $quality);
            if ($webp === null || strlen($webp) >= strlen($bytes)) {
                return null;
            }
            if (! $disk->put($key, $webp, ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable'])) {
                return null;
            }

            return $key;
        } finally {
            $lock->release();
        }
    }

    public function resize(string $bytes, int $width, int $quality): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > 12_000_000) {
            return null;
        }
        // GD native buffers can exceed PHP's reported usage. Leave headroom
        // before decoding (including rotation and the encoded source bytes).
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        if ($limit > 0 && memory_get_usage(true) + strlen($bytes) + $info[0] * $info[1] * 8 + 16_000_000 > $limit) {
            return null;
        }
        $orientation = 1;
        if ($info[2] === IMAGETYPE_JPEG) {
            $stream = tmpfile();
            if (! $stream) {
                return null;
            }
            try {
                if (fwrite($stream, $bytes) !== strlen($bytes)) {
                    return null;
                }
                rewind($stream);
                $exif = @exif_read_data($stream, 'IFD0');
                $orientation = (int) ($exif['Orientation'] ?? 1);
            } finally {
                fclose($stream);
            }
        }
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            return null;
        }
        $ratio = min(1, $width / ($orientation >= 5 && $orientation <= 8 ? $info[1] : $info[0]));
        $small = imagecreatetruecolor(max(1, (int) round($info[0] * $ratio)), max(1, (int) round($info[1] * $ratio)));
        try {
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $source, 0, 0, 0, 0, imagesx($small), imagesy($small), $info[0], $info[1]);
            // Rotate the small copy, not another full-size native buffer.
            $degrees = match ($orientation) {
                3 => 180, 5, 6, 7 => -90, 8 => 90, default => 0
            };
            if ($degrees !== 0) {
                $rotated = imagerotate($small, $degrees, 0);
                imagedestroy($small);
                $small = $rotated;
            }
            if (in_array($orientation, [2, 5], true)) {
                imageflip($small, IMG_FLIP_HORIZONTAL);
            } elseif (in_array($orientation, [4, 7], true)) {
                imageflip($small, IMG_FLIP_VERTICAL);
            }
            $output = tmpfile();
            if (! $output) {
                return null;
            }
            try {
                if (! imagewebp($small, $output, $quality)) {
                    return null;
                }
                rewind($output);
                $result = stream_get_contents($output);

                return $result ?: null;
            } finally {
                fclose($output);
            }
        } finally {
            imagedestroy($source);
            imagedestroy($small);
        }
    }
}
