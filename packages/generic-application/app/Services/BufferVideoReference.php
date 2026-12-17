<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Resolve the value stored in a Buffer video reference column.
 *
 * Generated reels store an S3 key. Ready-made promo videos may instead store
 * an external public URL so Buffer can fetch them directly without a redundant
 * download, FFmpeg pass, and re-upload.
 */
class BufferVideoReference
{
    public static function isPublicUrl(?string $reference): bool
    {
        $reference = trim((string) $reference);

        if (filter_var($reference, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return in_array(strtolower((string) parse_url($reference, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    public static function publicUrl(string $reference): string
    {
        return media_url($reference);
    }

    public static function previewUrl(string $reference): string
    {
        $reference = \App\Support\MediaStorage::ownedKey($reference) ?? $reference;

        return self::isPublicUrl($reference)
            ? $reference
            : media_disk()->temporaryUrl($reference, now()->addHours(2));
    }
}
