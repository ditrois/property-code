<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Lelang\CommissionYtdStat;
use App\Filament\Widgets\Lelang\DealsByStatusStat;
use App\Filament\Widgets\Lelang\InventoryStatsWidget;
use App\Filament\Widgets\Lelang\UpcomingAuctionsTable;
use BackedEnum;
use Filament\Pages\Page;

class LelangDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationLabel = 'Lelang Dashboard';

    protected static ?string $title = 'Dashboard Lelang';

    protected static ?int $navigationSort = 14;

    protected static ?string $slug = 'lelang-dashboard';

    protected string $view = 'filament.pages.lelang-dashboard';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['Admin', 'Property Lister']);
    }

    protected function getHeaderWidgets(): array
    {
        return [
            InventoryStatsWidget::class,
            DealsByStatusStat::class,
            CommissionYtdStat::class,
            UpcomingAuctionsTable::class,
        ];
    }

    public function getColumns(): array|int
    {
        return 1;
    }
}
