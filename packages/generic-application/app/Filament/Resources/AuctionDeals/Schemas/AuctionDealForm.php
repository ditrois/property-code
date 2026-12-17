<?php

namespace App\Filament\Resources\AuctionDeals\Schemas;

use App\Models\Auction;
use App\Models\AuctionDeal;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class AuctionDealForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Lelang & Pembeli')
                    ->schema([
                        Select::make('auction_id')
                            ->label('Lot Lelang')
                            ->options(fn () => Auction::query()
                                ->where('status', Auction::STATUS_ACTIVE)
                                ->orderBy('batas_akhir_penawaran')
                                ->get()
                                ->mapWithKeys(fn ($a) => [$a->id => $a->title.' (Rp '.number_format($a->harga_limit, 0, ',', '.').')']))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $auction = Auction::find($state);
                                if (! $auction) {
                                    return;
                                }
                                // Only a starting point. The ceiling is whatever
                                // the buyer agrees to, so it is offered at the
                                // limit price and expected to be edited upward.
                                $set('max_bid_amount', (int) $auction->harga_limit);
                            }),

                        Select::make('buyer_person_id')
                            ->label('Pembeli (terdaftar)')
                            ->relationship(
                                name: 'buyer',
                                titleAttribute: 'name',
                            )
                            ->searchable()
                            ->preload(),

                        TextInput::make('buyer_name')
                            ->label('Nama Pembeli (jika belum terdaftar)')
                            ->maxLength(255),

                        TextInput::make('buyer_phone')
                            ->label('Nomor WhatsApp')
                            ->tel()
                            ->maxLength(30),

                        Select::make('agent_user_id')
                            ->label('Agen Penanggung Jawab')
                            ->relationship('agent', 'name')
                            ->default(fn () => auth()->id())
                            ->searchable()
                            ->preload(),
                    ])
                    ->columns(2),

                Section::make('Harga & Komitmen')
                    ->schema([
                        TextInput::make('commission_rate')
                            ->label('Rate Komisi')
                            ->numeric()
                            ->step(0.0001)
                            ->suffix('× harga menang')
                            ->default((float) config('lelang.commission_rate', 0.05))
                            ->required()
                            ->helperText('0.05 = 5% dari harga transaksi jika menang. Tersimpan per deal, jadi perubahan default tidak mengubah deal lama.'),

                        TextInput::make('upfront_fee_amount')
                            ->label('Fee Awal')
                            ->numeric()
                            ->prefix('Rp')
                            ->default((int) config('lelang.upfront_fee_default', 1_000_000))
                            ->required(),

                        TextInput::make('max_bid_amount')
                            ->label('Batas Maksimum Bid')
                            ->numeric()
                            ->prefix('Rp')
                            ->required()
                            ->helperText('Batas yang disepakati dengan pembeli. Tidak dihitung otomatis — dengan komisi persentase, harga menang lebih tinggi justru menaikkan komisi, jadi batasnya harus dari kesepakatan.'),

                        DateTimePicker::make('upfront_fee_paid_at')
                            ->label('Tgl Fee Awal Dibayar'),

                        DateTimePicker::make('agreement_signed_at')
                            ->label('Tgl Perjanjian Ditandatangani'),

                        FileUpload::make('agreement_file_path')
                            ->label('File Perjanjian (PDF/scan)')
                            ->disk(media_disk_name('private'))
                            ->directory('lelang/agreements')
                            ->visibility('private')
                            ->acceptedFileTypes(['application/pdf', 'image/*']),
                    ])
                    ->columns(2),

                Section::make('Lelang & Hasil')
                    ->schema([
                        Select::make('bid_status')
                            ->label('Status Bid')
                            ->options([
                                AuctionDeal::BID_NOT_STARTED => 'Belum Mulai',
                                AuctionDeal::BID_BIDDING => 'Sedang Berjalan',
                                AuctionDeal::BID_WON => 'Menang',
                                AuctionDeal::BID_LOST => 'Kalah',
                            ])
                            ->default(AuctionDeal::BID_NOT_STARTED)
                            ->required(),

                        TextInput::make('win_price')
                            ->label('Harga Menang')
                            ->numeric()
                            ->prefix('Rp')
                            ->visible(fn (Get $get) => $get('bid_status') === AuctionDeal::BID_WON),

                        TextInput::make('commission_amount')
                            ->label('Komisi Final')
                            ->numeric()
                            ->prefix('Rp')
                            ->helperText('Terisi otomatis: jika menang = rate × harga menang, jika kalah = fee awal.'),

                        TextInput::make('down_payment_amount')
                            ->label('Uang Muka Pembeli')
                            ->numeric()
                            ->prefix('Rp'),

                        DateTimePicker::make('down_payment_paid_at')
                            ->label('Tgl Uang Muka Dibayar'),
                    ])
                    ->columns(2),

                Section::make('Penyelesaian & Catatan')
                    ->schema([
                        Select::make('settlement_status')
                            ->label('Status Penyelesaian')
                            ->options([
                                AuctionDeal::SETTLE_PENDING => 'Belum Mulai',
                                AuctionDeal::SETTLE_PAPERWORK => 'Mengurus Berkas (KPKNL/BPN)',
                                AuctionDeal::SETTLE_COMPLETED => 'Selesai',
                                AuctionDeal::SETTLE_CANCELLED => 'Dibatalkan',
                            ])
                            ->default(AuctionDeal::SETTLE_PENDING)
                            ->required(),

                        Select::make('status')
                            ->label('Status Deal')
                            ->options(AuctionDeal::statusOptions())
                            ->default(AuctionDeal::STATUS_LEAD)
                            ->required(),

                        Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(4)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }
}
