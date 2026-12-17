<?php

namespace App\Services;

/**
 * Remove non-public operational data before a caption reaches Buffer or a
 * Marketplace-ready issue. Unsafe lines are dropped as a whole so fragments
 * of URLs, internal identifiers, or unverified phone numbers cannot leak.
 */
class PublicCaptionSanitizer
{
    public static function clean(string $value): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $value) ?: [];
        $safe = array_filter(array_map('trim', $lines), function (string $line): bool {
            if ($line === '') {
                return false;
            }

            return ! preg_match(
                '/https?:\/\/|www\.|\bproperty\s*id\b|\/api\/v\d+|github\.com|\bledger\b|(?:\+?62|0)[\d\s-]{8,}/iu',
                $line,
            );
        });

        return implode("\n", $safe);
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, string>
     */
    public static function cleanList(array $values): array
    {
        return array_values(array_filter(array_map(
            fn (string $value): string => self::clean($value),
            $values,
        )));
    }
}

