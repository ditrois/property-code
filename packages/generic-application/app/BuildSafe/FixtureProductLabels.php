<?php

namespace App\BuildSafe;

use App\Models\BufferAccount;

/** UI labels only; the private caption and commercial-copy builder is absent. */
final class FixtureProductLabels
{
    public static function label(string $kind): string
    {
        return match ($kind) {
            BufferAccount::PRODUCT_JASA_PENGUKURAN => 'Jasa Pengukuran Ulang Tanah',
            BufferAccount::PRODUCT_PATOK_BPN => 'Jual Patok Tanah',
            BufferAccount::PRODUCT_JASA_KONTRAKTOR => 'Jasa Kontraktor',
            BufferAccount::PRODUCT_SOSMED_KOS => 'Sosmed Kos',
            BufferAccount::PRODUCT_JASA_DRONE => 'Jasa Drone',
            BufferAccount::PRODUCT_MASTER_CPNS => 'Master CPNS',
            BufferAccount::PRODUCT_LELANG => 'Lelang',
            BufferAccount::PRODUCT_LOKER_GIANYAR => 'Loker Gianyar',
            default => $kind,
        };
    }
}
