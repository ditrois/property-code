<?php

namespace App\Filament\Resources\AuctionDeals\Tables;

use App\Models\AuctionDeal;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AuctionDealsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('auction.title')
                    ->label('Lot Lelang')
                    ->searchable()
                    ->limit(50),

                TextColumn::make('buyer_display')
                    ->label('Pembeli')
                    ->state(fn ($record) => $record->buyer?->name ?? $record->buyer_name ?? '-')
                    ->description(fn ($record) => $record->buyer_phone),

                TextColumn::make('commission_rate')
                    ->label('Komisi')
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state * 100, 2, ',', '.'), '0'), ',').'%')
                    ->sortable(),
                TextColumn::make('status')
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

                TextColumn::make('commission_amount')
                    ->label('Komisi')
                    ->prefix('Rp ')
                    ->numeric(thousandsSeparator: '.')
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('agent.name')
                    ->label('Agen')
                    ->toggleable(),

                TextColumn::make('auction.tanggal_lelang')
                    ->label('Tgl Lelang')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(AuctionDeal::statusOptions()),

                SelectFilter::make('bid_status')
                    ->options([
                        AuctionDeal::BID_NOT_STARTED => 'Belum Mulai',
                        AuctionDeal::BID_BIDDING => 'Sedang Berjalan',
                        AuctionDeal::BID_WON => 'Menang',
                        AuctionDeal::BID_LOST => 'Kalah',
                    ]),

                SelectFilter::make('settlement_status')
                    ->options([
                        AuctionDeal::SETTLE_PENDING => 'Belum',
                        AuctionDeal::SETTLE_PAPERWORK => 'Mengurus Berkas',
                        AuctionDeal::SETTLE_COMPLETED => 'Selesai',
                        AuctionDeal::SETTLE_CANCELLED => 'Dibatalkan',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),

                Action::make('recordFeePaid')
                    ->label('Catat Fee Awal Dibayar')
                    ->icon('heroicon-o-banknotes')
                    ->color('info')
                    ->visible(fn (AuctionDeal $record) => $record->canRecordFeePaid())
                    ->schema([
                        DateTimePicker::make('paid_at')
                            ->label('Waktu Pembayaran')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function (AuctionDeal $record, array $data) {
                        $record->recordFeePaid(new \DateTimeImmutable($data['paid_at']));
                        Notification::make()->title('Fee awal tercatat')->success()->send();
                    }),

                Action::make('markAgreementSigned')
                    ->label('Tandai Perjanjian Ditandatangani')
                    ->icon('heroicon-o-document-check')
                    ->color('info')
                    ->visible(fn (AuctionDeal $record) => $record->canMarkAgreementSigned())
                    ->schema([
                        DateTimePicker::make('signed_at')
                            ->label('Waktu Tandatangan')
                            ->default(now())
                            ->required(),
                        FileUpload::make('agreement_file_path')
                            ->label('Upload File Perjanjian')
                            ->disk(media_disk_name('private'))
                            ->directory('lelang/agreements')
                            ->visibility('private')
                            ->acceptedFileTypes(['application/pdf', 'image/*']),
                    ])
                    ->action(function (AuctionDeal $record, array $data) {
                        $record->markAgreementSigned(
                            $data['agreement_file_path'] ?? null,
                            new \DateTimeImmutable($data['signed_at'])
                        );
                        Notification::make()->title('Perjanjian tercatat')->success()->send();
                    }),

                Action::make('markBidding')
                    ->label('Mulai Lelang')
                    ->icon('heroicon-o-megaphone')
                    ->color('warning')
                    ->visible(fn (AuctionDeal $record) => $record->canMarkBidding())
                    ->requiresConfirmation()
                    ->action(function (AuctionDeal $record) {
                        $record->markBiddingStarted();
                        Notification::make()->title('Status diubah ke "Sedang Lelang"')->success()->send();
                    }),

                Action::make('recordBidResult')
                    ->label('Catat Hasil Lelang')
                    ->icon('heroicon-o-trophy')
                    ->color('primary')
                    ->visible(fn (AuctionDeal $record) => $record->canRecordBidResult())
                    ->schema([
                        Select::make('result')
                            ->label('Hasil')
                            ->options([
                                'won' => 'Menang',
                                'lost' => 'Kalah',
                            ])
                            ->required()
                            ->live(),
                        TextInput::make('win_price')
                            ->label('Harga Menang')
                            ->numeric()
                            ->prefix('Rp')
                            ->required()
                            ->visible(fn (Get $get) => $get('result') === 'won'),
                    ])
                    ->action(function (AuctionDeal $record, array $data) {
                        if ($data['result'] === 'won') {
                            $record->recordBidWon((int) $data['win_price']);
                            Notification::make()->title('Menang lelang tercatat')->success()->send();
                        } else {
                            $record->recordBidLost();
                            Notification::make()->title('Kalah lelang tercatat')->success()->send();
                        }
                    }),

                Action::make('markSettled')
                    ->label('Tandai Selesai')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (AuctionDeal $record) => $record->canMarkSettled())
                    ->requiresConfirmation()
                    ->action(function (AuctionDeal $record) {
                        $record->markSettled();
                        Notification::make()->title('Deal ditandai selesai')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(fn () => auth()->user()?->role === 'Admin'),
                ]),
            ]);
    }
}
