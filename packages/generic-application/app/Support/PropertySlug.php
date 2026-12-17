<?php

namespace App\Support;

use Illuminate\Support\Str;

class PropertySlug
{
    public static function base(?string $title): string
    {
        $normalized = preg_replace_callback('/(?<![\d.,])\d+(?:[.,]\d+)+(?![\d.,])/u', function (array $match): string {
            $number = $match[0];
            // Indonesian thousands separators are not decimal points.
            if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $number)) {
                return str_replace('.', '', $number);
            }
            if (preg_match('/^\d{1,3}(?:\.\d{3})+,\d+$/', $number)) {
                return str_replace(',', '-koma-', str_replace('.', '', $number));
            }
            if (preg_match('/^\d+[.,]\d+$/', $number)) {
                return str_replace([',', '.'], '-koma-', $number);
            }

            // Do not guess the meaning of mixed/grouped punctuation.
            return $number;
        }, $title ?? '');

        return Str::slug($normalized) ?: 'properti';
    }
}
