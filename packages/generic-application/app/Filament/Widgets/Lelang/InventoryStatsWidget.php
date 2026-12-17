<?php

namespace App\Filament\Widgets\Lelang;

use App\Filament\Pages\LelangDashboard;
use App\Models\Auction;
use App\Models\AuctionSyncLog;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InventoryStatsWidget extends BaseWidget
{
    protected int|array|null $columns = 4;

    public static function canView(): bool
    {
        return LelangDashboard::canAccess();
    }

    protected function getStats(): array
    {
        $active = Auction::where('status', Auction::STATUS_ACTIVE)->count();
        $next7 = Auction::where('status', Auction::STATUS_ACTIVE)
            ->whereBetween('tanggal_lelang', [now(), now()->addDays(7)])
            ->count();

        // Lots without a date can't be surfaced as upcoming, so they need their
        // own stat — otherwise an incompletely entered lot is invisible here.
        $undated = Auction::where('status', Auction::STATUS_ACTIVE)
            ->whereNull('tanggal_lelang')
            ->count();

        $latest = AuctionSyncLog::query()->latest('id')->first();
        $hasErrors = $latest && ! empty($latest->errors);

        $syncLabel = $latest?->ended_at
            ? $latest->ended_at->diffForHumans()
            : 'Belum pernah';

        $syncDescription = $latest
            ? sprintf('Baru: %d • Diperbarui: %d', $latest->items_created, $latest->items_updated)
            : 'Jalankan lelang:fetch-and-push dari mesin IP Indonesia';

        return [
            Stat::make('Lelang Aktif', $active)->color('success'),
            Stat::make('Akan Datang (7 hari)', $next7)->color('primary'),
            Stat::make('Tanpa Tanggal', $undated)
                ->description($undated > 0 ? 'Lengkapi tanggal lelangnya' : 'Semua lot bertanggal')
                ->color($undated > 0 ? 'warning' : 'gray'),
            Stat::make('Sinkron Terakhir', $syncLabel)
                ->description($syncDescription)
                ->color($hasErrors ? 'danger' : 'gray'),
        ];
    }
}
