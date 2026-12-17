<?php

namespace App\Filament\Widgets\Promotor;

use App\Models\Transaction;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EarningsStatsWidget extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role === 'Promotor';
    }

    protected function getStats(): array
    {
        $userId = auth()->id();
        $year = now()->year;

        $ytdTransactions = Transaction::whereHas('property', fn ($q) => $q->where('property_lister_id', $userId))
            ->whereYear('created_at', $year)
            ->get(['id', 'total_commission', 'commission_payments']);

        $allMine = Transaction::whereHas('property', fn ($q) => $q->where('property_lister_id', $userId))
            ->get(['total_commission', 'commission_payments']);

        $pending = $allMine->sum(function (Transaction $t): float {
            $paid = collect($t->commission_payments ?? [])->sum(fn ($p) => (float) ($p['amount'] ?? 0));
            return max(0.0, ((float) $t->total_commission) - $paid);
        });

        return [
            Stat::make('Properti Terjual Tahun Ini', (string) $ytdTransactions->count())
                ->description("Transaksi properti yang Anda list di {$year}")
                ->color('primary'),

            Stat::make(
                'Total Komisi Tahun Ini',
                'Rp ' . $this->formatIdr((float) $ytdTransactions->sum('total_commission'))
            )
                ->description('Komisi gross dari properti Anda (sebelum bagi hasil)')
                ->color('success'),

            Stat::make(
                'Belum Dibayar Pembeli',
                'Rp ' . $this->formatIdr($pending)
            )
                ->description('Sisa komisi belum dilunasi pembeli')
                ->color($pending > 0 ? 'warning' : 'gray'),
        ];
    }

    private function formatIdr(float $price): string
    {
        if ($price >= 1_000_000_000) {
            $value = $price / 1_000_000_000;
            return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',') . ' Miliar';
        }
        if ($price >= 1_000_000) {
            $value = $price / 1_000_000;
            return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',') . ' Juta';
        }
        if ($price >= 1_000) {
            $value = $price / 1_000;
            return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',') . ' Ribu';
        }
        return number_format($price, 0, ',', '.');
    }
}
