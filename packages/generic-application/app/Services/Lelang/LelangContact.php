<?php

namespace App\Services\Lelang;

use App\Support\CatalogueProfile;

final class LelangContact
{
    public static function whatsappInternational(): string
    {
        return CatalogueProfile::telephone(auction: true) ?? '';
    }

    public static function whatsappDisplay(): string
    {
        return trim(chunk_split(self::whatsappInternational(), 3, ' '));
    }

    public static function whatsappUrl(string $message): ?string
    {
        return CatalogueProfile::whatsapp($message, auction: true);
    }
}
