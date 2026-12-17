<?php

namespace App\Support;

final class CatalogueProfile
{
    public const FALLBACK_ASSET = 'catalogue/illustration.svg';

    public static function name(): string
    {
        $name = trim((string) config('catalogue-profile.name'));

        return $name !== '' ? $name : 'Property Catalogue';
    }

    public static function telephone(bool $auction = false): ?string
    {
        $value = trim((string) config($auction ? 'catalogue-profile.auction_whatsapp' : 'catalogue-profile.whatsapp'));
        if (! preg_match('/\A\+?[\d ()-]+\z/D', $value)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return preg_match('/\A[1-9][0-9]{7,14}\z/D', $digits) ? $digits : null;
    }

    public static function whatsapp(?string $message = null, bool $auction = false): ?string
    {
        $digits = self::telephone($auction);

        return $digits === null ? null : 'https://wa.me/'.$digits.($message === null ? '' : '?text='.rawurlencode($message));
    }

    public static function social(string $platform): ?string
    {
        $hosts = ['tiktok' => 'www.tiktok.com', 'instagram' => 'www.instagram.com'];
        if (! isset($hosts[$platform])) {
            return null;
        }

        $url = trim((string) config('catalogue-profile.'.$platform));
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false && ($parts['scheme'] ?? null) === 'https'
            && ($parts['host'] ?? null) === $hosts[$platform] && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! isset($parts['port']) && ! empty($parts['path']) && $parts['path'] !== '/'
            ? $url : null;
    }
}
