<?php

namespace App\Filament\Resources\AuctionDeals\Schemas;

use App\Models\AuctionDeal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AuctionDealInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ringkasan')
                    ->schema([
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn ($state) => AuctionDeal::statusOptions()[$state] ?? $state)
                            ->color(fn ($state) => match ($state) {
                                AuctionDeal::STATUS_LEAD => 'gray',
                                AuctionDeal::STATUS_FEE_PAID => 'info',
                                AuctionDeal::STATUS_AGREEMENT_SIGNED => 'info',
                                AuctionDeal::STATUS_BIDDING => 'warning',
                                AuctionDeal::STATUS_WON => 'success',
                                AuctionDeal::STATUS_LOST => 'danger',
                                AuctionDeal::STATUS_SETTLED => 'success',
                                AuctionDeal::STATUS_CANCELLED => 'gray',
                                default => 'gray',
                            }),
                        TextEntry::make('auction.title')->label('Lot Lelang')->columnSpanFull(),
                        TextEntry::make('buyer.name')->label('Pembeli (terdaftar)')->placeholder('-'),
                        TextEntry::make('buyer_name')->label('Nama Pembeli')->placeholder('-'),
                        TextEntry::make('buyer_phone')->label('Nomor WA')->placeholder('-'),
                        TextEntry::make('agent.name')->label('Agen')->placeholder('-'),
                    ])
                    ->columns(2),

                Section::make('Harga & Pembayaran')
                    ->schema([
                        TextEntry::make('commission_rate')
                            ->label('Rate Komisi')
                            ->helperText('Dari harga transaksi jika menang.')
                            ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state * 100, 2, ',', '.'), '0'), ',').'%'),
                        TextEntry::make('upfront_fee_amount')->label('Fee Awal')->prefix('Rp ')->numeric(thousandsSeparator: '.'),
                        TextEntry::make('upfront_fee_paid_at')->label('Fee Dibayar')->dateTime()->placeholder('-'),
                        TextEntry::make('agreement_signed_at')->label('Perjanjian Ditandatangani')->dateTime()->placeholder('-'),
                        TextEntry::make('max_bid_amount')->label('Batas Maks Bid')->prefix('Rp ')->numeric(thousandsSeparator: '.'),
                        TextEntry::make('down_payment_amount')->label('Uang Muka')->prefix('Rp ')->numeric(thousandsSeparator: '.')->placeholder('-'),
                    ])
                    ->columns(2),

                Section::make('Hasil Lelang & Penyelesaian')
                    ->schema([
                        TextEntry::make('bid_status')->label('Status Bid')->badge(),
                        TextEntry::make('win_price')->label('Harga Menang')->prefix('Rp ')->numeric(thousandsSeparator: '.')->placeholder('-'),
                        TextEntry::make('commission_amount')->label('Komisi Final')->prefix('Rp ')->numeric(thousandsSeparator: '.')->placeholder('-'),
                        TextEntry::make('settlement_status')->label('Status Penyelesaian')->badge(),
                        TextEntry::make('notes')->label('Catatan')->placeholder('-')->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }
}
