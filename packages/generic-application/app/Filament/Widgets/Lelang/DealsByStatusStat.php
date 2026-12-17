<?php

namespace App\Filament\Widgets\Lelang;

use App\Filament\Pages\LelangDashboard;
use App\Models\AuctionDeal;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DealsByStatusStat extends BaseWidget
{
    protected int|array|null $columns = 4;

    public static function canView(): bool
    {
        return LelangDashboard::canAccess();
    }

    protected function getStats(): array
    {
        $leads = AuctionDeal::where('status', AuctionDeal::STATUS_LEAD)->count();
        $feePaid = AuctionDeal::where('status', AuctionDeal::STATUS_FEE_PAID)->count();
        $bidding = AuctionDeal::whereIn('status', [
            AuctionDeal::STATUS_AGREEMENT_SIGNED,
            AuctionDeal::STATUS_BIDDING,
        ])->count();
        $won = AuctionDeal::where('status', AuctionDeal::STATUS_WON)->count();

        return [
            Stat::make('Lead', $leads)->color('gray'),
            Stat::make('Fee Awal Dibayar', $feePaid)->color('info'),
            Stat::make('Sedang Diproses', $bidding)->color('warning'),
            Stat::make('Menang (belum settled)', $won)->color('success'),
        ];
    }
}
