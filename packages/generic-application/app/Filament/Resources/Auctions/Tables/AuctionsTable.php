<?php

namespace App\Filament\Resources\Auctions\Tables;

use App\Filament\Actions\AuctionSocialReviewActions;
use App\Filament\Resources\AuctionDeals\AuctionDealResource;
use App\Filament\Resources\Auctions\Pages\ListAuctions;
use App\Models\Auction;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AuctionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('batas_akhir_penawaran', 'asc')
            ->columns([
                ImageColumn::make('cover_photo')
                    ->label('Foto')
                    ->state(fn ($record) => $record->cover_photo)
                    ->square()
                    ->size(64)
                    ->defaultImageUrl(url('/images/placeholder.svg')),

                TextColumn::make('title')
                    ->label('Judul')
                    // Everything this column prints, not just the title: the lot
                    // code, category and KPKNL are shown in the description
                    // below it, and a fact you can read on the row but cannot
                    // search for reads as broken search. `external_id` is here
                    // because it is what gets pasted in from a KPKNL document.
                    ->searchable(['title', 'kode_lot', 'category', 'kpknl_name', 'external_id'])
                    ->limit(60)
                    ->wrap()
                    ->description(fn ($record) => trim(implode(' • ', array_filter([
                        $record->kode_lot,
                        $record->category,
                        $record->kpknl_name,
                    ])))),

                TextColumn::make('kota')
                    ->label('Kota / Kabupaten')
                    // Same reasoning: the kecamatan is in the description, and
                    // the address is how a lot is described over WhatsApp.
                    ->searchable(['kota', 'kecamatan', 'alamat'])
                    ->description(fn ($record) => $record->kecamatan ?? null)
                    ->toggleable(),

                TextColumn::make('harga_limit')
                    ->label('Harga Limit')
                    ->prefix('Rp ')
                    ->numeric(thousandsSeparator: '.')
                    ->description(function ($record) {
                        if ($record->harga_limit_per_are === null) {
                            return null;
                        }

                        return '/are: Rp '.number_format($record->harga_limit_per_are, 0, ',', '.');
                    })
                    ->sortable(),

                TextColumn::make('batas_akhir_penawaran')
                    ->label('Batas Akhir Penawaran')
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('tanggal_lelang')
                    ->label('Tanggal Lelang')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        Auction::STATUS_ACTIVE => 'success',
                        Auction::STATUS_ENDED => 'gray',
                        Auction::STATUS_ARCHIVED => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('social_posting_enabled')
                    ->label('Posting Sosial')
                    ->badge()
                    ->formatStateUsing(fn (Auction $record): string => $record->canBePostedToSocialMedia() ? 'Diizinkan' : 'Ditahan')
                    ->color(fn (Auction $record): string => $record->canBePostedToSocialMedia() ? 'success' : 'warning')
                    ->sortable(),

                TextColumn::make('deals_count')
                    ->label('Deal')
                    ->counts('deals')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        Auction::STATUS_ACTIVE => 'Active',
                        Auction::STATUS_ENDED => 'Ended',
                        Auction::STATUS_ARCHIVED => 'Archived',
                    ]),

                SelectFilter::make('category')
                    // Derived from the rows themselves now that categories are
                    // typed in by hand rather than fixed by the upstream feed.
                    ->options(fn () => Auction::query()
                        ->whereNotNull('category')
                        ->distinct()
                        ->orderBy('category')
                        ->pluck('category', 'category')
                        ->all()),

                SelectFilter::make('social_posting_enabled')
                    ->label('Posting Sosial')
                    ->options([
                        1 => 'Aktif',
                        0 => 'Nonaktif',
                    ]),

                Filter::make('batas_akhir_penawaran')
                    ->label('Batas Akhir Penawaran')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Dari'),
                        Forms\Components\DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'], fn ($q, $d) => $q->whereDate('batas_akhir_penawaran', '>=', $d))
                            ->when($data['until'], fn ($q, $d) => $q->whereDate('batas_akhir_penawaran', '<=', $d));
                    }),

                Filter::make('harga_limit')
                    ->form([
                        Forms\Components\TextInput::make('min_limit')->label('Limit Min')->numeric()->prefix('Rp'),
                        Forms\Components\TextInput::make('max_limit')->label('Limit Maks')->numeric()->prefix('Rp'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['min_limit'], fn ($q, $v) => $q->where('harga_limit', '>=', $v))
                            ->when($data['max_limit'], fn ($q, $v) => $q->where('harga_limit', '<=', $v));
                    }),
            ])
            ->filtersFormColumns(3)
            ->recordActions([
                ...AuctionSocialReviewActions::all(),
                ViewAction::make(),
                EditAction::make()->visible(fn () => auth()->user()?->role === 'Admin'),
                Action::make('toggleSocialPosting')
                    ->label(fn (Auction $record): string => $record->social_posting_enabled
                        ? 'Jangan Posting'
                        : 'Aktifkan Posting')
                    ->icon(fn (Auction $record): string => $record->social_posting_enabled
                        ? 'heroicon-o-no-symbol'
                        : 'heroicon-o-check-circle')
                    ->color(fn (Auction $record): string => $record->social_posting_enabled ? 'danger' : 'success')
                    ->visible(fn (): bool => auth()->user()?->role === 'Admin')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Auction $record): string => $record->social_posting_enabled
                        ? 'Hentikan posting lot ini?'
                        : 'Aktifkan kembali posting lot ini?')
                    ->schema(fn (Auction $record): array => $record->social_posting_enabled ? [
                        Forms\Components\Textarea::make('reason')
                            ->label('Alasan')
                            ->rows(3)
                            ->maxLength(2000),
                    ] : [])
                    ->action(function (Auction $record, array $data): void {
                        $enabling = ! $record->social_posting_enabled;
                        $record->update([
                            'social_posting_enabled' => $enabling,
                            'social_posting_disabled_reason' => $enabling ? null : ($data['reason'] ?? null),
                        ]);

                        Notification::make()
                            ->title($enabling
                                ? 'Posting sosial diaktifkan kembali'
                                : 'Posting sosial dinonaktifkan')
                            ->body($enabling
                                ? 'Toggle aktif. Lot tetap memerlukan persetujuan admin yang berlaku dan syarat pemilihan lainnya.'
                                : 'Lot tidak akan dipilih untuk posting baru di Buffer atau Facebook Marketplace.')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(fn () => auth()->user()?->role === 'Admin'),
                ]),
            ])
            ->emptyStateHeading(fn ($livewire): string => filled($livewire->getTableSearch())
                ? 'Tidak ada lot yang cocok'
                : 'Belum ada lot lelang')
            ->emptyStateDescription(fn ($livewire): ?string => self::isScopedByTab($livewire)
                ? 'Pencarian hanya mencakup tab Aktif. Lot yang sudah berakhir atau diarsipkan tidak ikut dicari.'
                : null)
            ->emptyStateActions([
                // The tab keeps scoping the search on purpose — a row set that
                // contradicts the highlighted tab would be worse than a miss,
                // and it must never look like an ended lot is still active. But
                // lelang:expire-passed runs daily, so most of the inventory sits
                // outside the default tab, and "I searched a lot I know exists
                // and got nothing" is the common experience. One click, search
                // intact.
                Action::make('searchAllStatuses')
                    ->label('Cari di semua status')
                    ->icon('heroicon-o-magnifying-glass')
                    ->color('gray')
                    ->visible(fn ($livewire): bool => self::isScopedByTab($livewire))
                    ->action(function ($livewire): void {
                        $livewire->activeTab = 'all';

                        // Assigning the property server-side does not fire
                        // Livewire's updated hook, so nothing else resets the
                        // paginator: without this, a click from page 3 lands on
                        // page 3 of a different result set.
                        $livewire->resetPage();
                    }),
            ]);
    }

    /**
     * Is an unproductive search being narrowed by the status tab rather than by
     * the term itself?
     */
    private static function isScopedByTab(mixed $livewire): bool
    {
        return filled($livewire->getTableSearch())
            && $livewire instanceof ListAuctions
            && ($livewire->activeTab ?? 'active') !== 'all';
    }
}
