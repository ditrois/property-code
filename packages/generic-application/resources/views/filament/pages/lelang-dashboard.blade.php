<x-filament-panels::page>
    <div class="space-y-6">
        @livewire(\App\Filament\Widgets\Lelang\InventoryStatsWidget::class)
        @livewire(\App\Filament\Widgets\Lelang\DealsByStatusStat::class)
        @livewire(\App\Filament\Widgets\Lelang\CommissionYtdStat::class)
        @livewire(\App\Filament\Widgets\Lelang\UpcomingAuctionsTable::class)
    </div>
</x-filament-panels::page>
