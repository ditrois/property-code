<?php

namespace App\Filament\Widgets\Lelang;

use App\Filament\Pages\LelangDashboard;
use App\Models\AuctionDeal;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CommissionYtdStat extends BaseWidget
{
    protected int|array|null $columns = 3;

    public static function canView(): bool
    {
        return LelangDashboard::canAccess();
    }

    protected function getStats(): array
    {
        $ytd = (int) AuctionDeal::query()
            ->whereYear('updated_at', now()->year)
            ->whereIn('status', [AuctionDeal::STATUS_WON, AuctionDeal::STATUS_LOST, AuctionDeal::STATUS_SETTLED])
            ->sum('commission_amount');

        $month = (int) AuctionDeal::query()
            ->whereYear('updated_at', now()->year)
            ->whereMonth('updated_at', now()->month)
            ->whereIn('status', [AuctionDeal::STATUS_WON, AuctionDeal::STATUS_LOST, AuctionDeal::STATUS_SETTLED])
            ->sum('commission_amount');

        $potential = (int) AuctionDeal::query()
            ->whereIn('status', [
                AuctionDeal::STATUS_LEAD,
                AuctionDeal::STATUS_FEE_PAID,
                AuctionDeal::STATUS_AGREEMENT_SIGNED,
                AuctionDeal::STATUS_BIDDING,
            ])
            ->sum('upfront_fee_amount');

        return [
            Stat::make('Komisi YTD', 'Rp '.number_format($ytd, 0, ',', '.'))->color('success'),
            Stat::make('Komisi Bulan Ini', 'Rp '.number_format($month, 0, ',', '.'))->color('primary'),
            Stat::make('Pipeline (fee awal terikat)', 'Rp '.number_format($potential, 0, ',', '.'))->color('gray'),
        ];
    }
}
