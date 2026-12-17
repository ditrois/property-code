<?php

namespace App\Support;

final class RupiahAmount
{
    public static function compact(float $amount): string
    {
        if ($amount >= 1_000_000_000) {
            return 'Rp '.self::decimal($amount / 1_000_000_000).' miliar';
        }
        if ($amount >= 1_000_000) {
            return 'Rp '.self::decimal($amount / 1_000_000).' juta';
        }

        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    public static function decimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
