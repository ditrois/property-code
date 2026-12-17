<?php

namespace App\Filament\Widgets\PropertyLister;

use App\Models\AuctionDeal;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AuctionPipelineStatsWidget extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role === 'Property Lister';
    }

    protected function getStats(): array
    {
        $userId = auth()->id();

        $active = AuctionDeal::where('agent_user_id', $userId)
            ->whereNotIn('status', [
                AuctionDeal::STATUS_LOST,
                AuctionDeal::STATUS_SETTLED,
                AuctionDeal::STATUS_CANCELLED,
            ])
            ->count();

        $awaitingAgreement = AuctionDeal::where('agent_user_id', $userId)
            ->where('status', AuctionDeal::STATUS_FEE_PAID)
            ->count();

        $wonThisMonth = AuctionDeal::where('agent_user_id', $userId)
            ->whereIn('status', [AuctionDeal::STATUS_WON, AuctionDeal::STATUS_SETTLED])
            ->whereYear('updated_at', now()->year)
            ->whereMonth('updated_at', now()->month)
            ->count();

        return [
            Stat::make('Deal Aktif', (string) $active)
                ->description('Belum selesai / kalah / dibatalkan')
                ->color($active > 0 ? 'primary' : 'gray')
                ->url(url('/dashboard/auction-deals')),

            Stat::make('Menunggu Tanda Tangan Perjanjian', (string) $awaitingAgreement)
                ->description('Fee awal sudah dibayar, perjanjian belum ditandatangani')
                ->color($awaitingAgreement > 0 ? 'warning' : 'gray'),

            Stat::make('Menang Bulan Ini', (string) $wonThisMonth)
                ->description('Lelang yang dimenangkan ' . now()->format('M Y'))
                ->color($wonThisMonth > 0 ? 'success' : 'gray'),
        ];
    }
}
