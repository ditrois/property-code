<?php

namespace App\Filament\Widgets\PropertyLister;

use App\Models\AuctionDeal;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class ActiveAuctionDealsTableWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role === 'Property Lister';
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Deal Lelang Aktif Saya')
            ->query(
                AuctionDeal::query()
                    ->where('agent_user_id', auth()->id())
                    ->whereNotIn('status', [
                        AuctionDeal::STATUS_LOST,
                        AuctionDeal::STATUS_SETTLED,
                        AuctionDeal::STATUS_CANCELLED,
                    ])
                    ->with('auction')
                    ->orderBy('updated_at', 'desc')
            )
            ->paginated([10, 25])
            ->defaultPaginationPageOption(10)
            ->columns([
                TextColumn::make('auction.title')
                    ->label('Lot Lelang')
                    ->limit(50)
                    ->searchable(),
                TextColumn::make('buyer_name')
                    ->label('Pembeli')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => AuctionDeal::statusOptions()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        AuctionDeal::STATUS_LEAD => 'gray',
                        AuctionDeal::STATUS_FEE_PAID => 'warning',
                        AuctionDeal::STATUS_AGREEMENT_SIGNED => 'info',
                        AuctionDeal::STATUS_BIDDING => 'primary',
                        AuctionDeal::STATUS_WON => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('upfront_fee_paid_at')
                    ->label('Fee Dibayar')
                    ->dateTime('d M Y')
                    ->placeholder('Belum'),
                TextColumn::make('agreement_signed_at')
                    ->label('Perjanjian Ditandatangani')
                    ->dateTime('d M Y')
                    ->placeholder('Belum'),
                TextColumn::make('auction.tanggal_lelang')
                    ->label('Jadwal Lelang')
                    ->dateTime('d M Y H:i'),
            ])
            ->emptyStateHeading('Belum ada deal lelang aktif')
            ->emptyStateDescription('Deal yang Anda buat di /dashboard/auction-deals akan muncul di sini.');
    }
}
