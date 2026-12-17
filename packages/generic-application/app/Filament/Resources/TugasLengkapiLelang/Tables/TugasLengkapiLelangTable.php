<?php

namespace App\Filament\Resources\TugasLengkapiLelang\Tables;

use App\Filament\Resources\Auctions\Schemas\AuctionResearchFields;
use App\Filament\Resources\TugasLengkapiLelang\TugasLengkapiLelangResource;
use App\Models\Auction;
use App\Services\Lelang\LotDetailChecklist;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TugasLengkapiLelangTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(TugasLengkapiLelangResource::incompleteQuery())
            ->columns([
                TextColumn::make('title')
                    ->label('Lot')
                    ->wrap()
                    ->searchable()
                    ->description(fn (Auction $record): string => trim(implode(' • ', array_filter([
                        $record->kota,
                        $record->kecamatan,
                    ])))),

                TextColumn::make('batas_akhir_penawaran')
                    ->label('Batas Penawaran')
                    ->since()
                    ->description(fn (Auction $record): ?string => $record->batas_akhir_penawaran?->format('d M Y')),

                TextColumn::make('missing_items')
                    ->label('Yang Kurang')
                    ->state(fn (Auction $record): array => LotDetailChecklist::missingLabels($record))
                    ->listWithLineBreaks()
                    ->badge()
                    ->color('warning'),
            ])
            ->recordActions([
                // A modal rather than a link to the full auction form. That form
                // is seven sections of upstream data, and this job is six fields
                // — doing it somewhere a stray keystroke in the title hands the
                // lot to manual ownership is the fastest route to a lot that
                // stops receiving its deadline.
                Action::make('lengkapiData')
                    ->label('Lengkapi Data')
                    ->icon('heroicon-o-pencil-square')
                    ->button()
                    ->modalHeading(fn (Auction $record): string => 'Lengkapi Data — '.$record->title)
                    // The address is what the research starts from, so it should
                    // be in front of whoever is typing rather than a tab away.
                    ->modalDescription(fn (Auction $record): ?string => $record->alamat)
                    ->modalWidth('3xl')
                    ->modalSubmitActionLabel('Simpan')
                    ->fillForm(fn (Auction $record): array => $record->only([
                        'titik_koordinat',
                        'link_gmaps',
                        'zona',
                        'lebar_jalan',
                        'akses_jalan',
                        'hadap_ke',
                        'photo_bidang',
                        'detail_tidak_tersedia',
                    ]))
                    // Two columns keep the short research fields compact.
                    ->schema([
                        Grid::make(2)->schema(AuctionResearchFields::all()),
                    ])
                    ->action(function (Auction $record, array $data): void {
                        // Only local columns are ever in $data, so this path
                        // cannot detach a lot from the sync by construction.
                        $record->update($data);

                        Notification::make()
                            ->title('Data lot diperbarui')
                            ->success()
                            ->send();
                    }),

                Action::make('bukaSumber')
                    ->label('Buka di lelang.go.id')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (Auction $record): ?string => $record->detail_url)
                    ->openUrlInNewTab()
                    // A hand-entered lot has no upstream page by definition.
                    ->visible(fn (Auction $record): bool => filled($record->detail_url)),
            ])
            ->emptyStateHeading('Semua lot yang sedang dipromosikan sudah lengkap')
            ->emptyStateDescription('Lot tanpa foto, atau yang batas penawarannya tinggal sebentar, tidak muncul di sini — lot itu memang tidak akan diposting.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
