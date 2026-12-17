<?php

namespace App\Filament\Widgets\Lelang;

use App\Filament\Pages\LelangDashboard;
use App\Models\Auction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class UpcomingAuctionsTable extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return LelangDashboard::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Lelang 7 Hari ke Depan')
            ->query(
                Auction::query()
                    ->where('status', Auction::STATUS_ACTIVE)
                    ->whereBetween('tanggal_lelang', [now(), now()->addDays(7)])
                    ->orderBy('tanggal_lelang')
            )
            ->columns([
                TextColumn::make('tanggal_lelang')
                    ->label('Jadwal')
                    ->dateTime(),
                TextColumn::make('title')
                    ->label('Lot')
                    ->limit(60)
                    ->searchable(),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge(),
                TextColumn::make('kota')
                    ->label('Kota'),
                TextColumn::make('harga_limit')
                    ->label('Limit')
                    ->prefix('Rp ')
                    ->numeric(thousandsSeparator: '.'),
                TextColumn::make('harga_limit_per_are')
                    ->label('Limit / Are')
                    ->prefix('Rp ')
                    ->numeric(thousandsSeparator: '.')
                    ->state(fn ($r) => $r?->harga_limit_per_are)
                    ->placeholder('-'),
                TextColumn::make('deals_count')
                    ->label('Deal')
                    ->counts('deals'),
            ])
            ->emptyStateHeading('Tidak ada lelang dalam 7 hari ke depan');
    }
}
