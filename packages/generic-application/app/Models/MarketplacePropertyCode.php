<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

class MarketplacePropertyCode extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(function (MarketplacePropertyCode $allocation): void {
            if ($allocation->isDirty(['code', 'property_id'])) {
                throw new RuntimeException('Marketplace property codes are permanent.');
            }
        });
        static::deleting(fn () => throw new RuntimeException('Retired Marketplace codes must not be deleted or reused.'));
    }

    // No cascading foreign key: allocated codes remain retired after hard deletes.
    public static function allocate(int $propertyId): string
    {
        if ($existing = static::where('property_id', $propertyId)->value('code')) {
            return $existing;
        }
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $alphabet = $letters.$digits;
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $parts = [$letters[random_int(0, strlen($letters) - 1)], $digits[random_int(0, strlen($digits) - 1)], $alphabet[random_int(0, strlen($alphabet) - 1)]];
            shuffle($parts);
            try {
                return static::create(['property_id' => $propertyId, 'code' => implode('', $parts)])->code;
            } catch (UniqueConstraintViolationException $error) {
                if ($existing = static::where('property_id', $propertyId)->lockForUpdate()->value('code')) {
                    return $existing;
                }
                // A collision on the code index retries; never overwrite another property.
            }
        }

        throw new RuntimeException('Cannot allocate a unique three-character Marketplace code.');
    }
}
