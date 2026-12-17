<?php

namespace App\Filament\Resources\Properties\Tables;

use App\Jobs\GenerateRumah123Export;
use App\Models\Property;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Filament\Forms;
use Illuminate\Database\Eloquent\Builder;
use App\Models\PropertyCategory;
use App\Models\Location;
use App\Models\People;

if (!function_exists('format_price_idr')) {
    /**
     * Format price in Indonesian format (Ribu, Juta, Miliar)
     */
    function format_price_idr($price)
    {
        if ($price >= 1000000000) {
            $value = $price / 1000000000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Miliar';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000000) {
            $value = $price / 1000000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Juta';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000) {
            $value = $price / 1000;
            $formatted = number_format($value, 3, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Ribu';
            return str_replace(',00', '', $formatted);
        }
        
        return number_format($price, 0, ',', '.');
    }
}

class PropertiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // The title description reads people for every visible admin row.
            // Eager-load once per page, without loading private contacts for
            // roles whose table never displays them.
            ->modifyQueryUsing(fn (Builder $query) => $query->when(
                auth()->user()?->role === 'Admin',
                fn (Builder $query) => $query->with('people:id,name'),
            ))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('marketplaceCode.code')
                    ->label('Kode Marketplace')
                    ->searchable()
                    ->copyable()
                    ->placeholder('Belum dialokasikan'),
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->description(function ($record) {
                        $parts = [];

                        if ($record->type) {
                            $parts[] = $record->type;
                        }

                        if (auth()->user()?->role === 'Admin'
                            && $record->people
                            && $record->people->count() > 0) {
                            $parts[] = $record->people->pluck('name')->join(', ');
                        }

                        return implode(' • ', $parts);
                    }),
                    
                TextColumn::make('harga_jual')
                    ->label('Harga Jual Global')
                    ->formatStateUsing(function ($record) {
                        $hargaGlobal = $record->harga_global ?? $record->harga_jual;
                        return 'Rp ' . format_price_idr($hargaGlobal);
                    })
                    ->description(fn ($record) => $record->harga_per === 'are' ? 'Per are: Rp ' . format_price_idr($record->harga_jual) : null)
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Published' => 'success',
                        'Draft' => 'warning',
                        'Sold' => 'danger',
                        'Cancel' => 'danger',
                        'Expired' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('priority')
                    ->label('Prioritas')
                    ->badge()
                    ->placeholder('-')
                    ->color(fn (?string $state): string => match ($state) {
                        Property::PRIORITY_HIGH => 'danger',
                        Property::PRIORITY_PAID_ENDORSE => 'warning',
                        Property::PRIORITY_MEDIUM => 'info',
                        Property::PRIORITY_LOW => 'gray',
                        default => 'gray',
                    })
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('komisi')
                    ->label('Komisi')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('category.name')
                    ->label('Category')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('location.full_path')
                    ->label('Lokasi')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('luas_tanah')
                    ->label('Luas Tanah (m²)')
                    ->suffix(' m²')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lebar_jalan')
                    ->label('Lebar Jalan (m)')
                    ->suffix(' m')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('akses_jalan')
                    ->label('Akses Jalan')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('hook')
                    ->label('Hook')
                    ->boolean()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lebar_depan')
                    ->label('Lebar Depan (m)')
                    ->suffix(' m')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('panjang')
                    ->label('Panjang (m)')
                    ->suffix(' m')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('zona')
                    ->label('Zona')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('titik_koordinat')
                    ->label('Titik Koordinat')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => auth()->user()->role !== 'Promotor'),
                TextColumn::make('pajak')
                    ->label('Pajak')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lister.name')
                    ->label('Property Lister')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('posted_on_rumah123_at')
                    ->label('Rumah123')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->getStateUsing(fn (Property $record): bool => $record->posted_on_rumah123_at !== null)
                    ->tooltip(fn (Property $record): ?string => $record->posted_on_rumah123_at?->diffForHumans())
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('posted_on_rumah123_at', $direction))
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options([
                        'Dijual' => 'Dijual',
                        'Disewakan' => 'Disewakan',
                    ])
                    ->label('Tipe'),

                SelectFilter::make('status')
                    ->options([
                        'Draft' => 'Draft',
                        'Published' => 'Published',
                        'Sold' => 'Sold',
                        'Cancel' => 'Cancel',
                        'Expired' => 'Expired',
                    ])
                    ->label('Status'),

                SelectFilter::make('priority')
                    ->options(Property::getPriorityOptions())
                    ->label('Prioritas'),

                SelectFilter::make('property_lister_id')
                    ->relationship('lister', 'name')
                    ->searchable()
                    ->preload()
                    ->label('Property Lister'),

                SelectFilter::make('category_id')
                    ->options(function () {
                        return PropertyCategory::all()->mapWithKeys(function ($category) {
                            return [$category->id => $category->full_path];
                        });
                    })
                    ->searchable()
                    ->preload()
                    ->label('Kategori Properti'),

                SelectFilter::make('location_id')
                    ->options(function () {
                        return Location::all()->mapWithKeys(function ($location) {
                            return [$location->id => $location->full_path];
                        });
                    })
                    ->searchable()
                    ->preload()
                    ->label('Lokasi'),
                
                SelectFilter::make('people')
                    ->options(function () {
                        return People::all()->mapWithKeys(function ($person) {
                            return [$person->id => "{$person->name} ({$person->category})"];
                        });
                    })
                    ->query(function (Builder $query, array $data) {
                        if (filled($data['value'])) {
                            $query->whereHas('people', function (Builder $query) use ($data) {
                                $query->where('people.id', $data['value']);
                            });
                        }
                    })
                    ->searchable()
                    ->preload()
                    ->label('Orang Terkait'),

                SelectFilter::make('harga_per')
                    ->options([
                        'are' => 'Per Are',
                        'global' => 'Global',
                    ])
                    ->label('Harga Per'),
                
                Filter::make('harga_jual')
                    ->form([
                        Forms\Components\TextInput::make('min_harga_jual')
                            ->label('Harga Jual Minimal')
                            ->numeric()
                            ->prefix('Rp')
                            ->helperText('Contoh: 1000000 untuk 1 Juta'),
                        Forms\Components\TextInput::make('max_harga_jual')
                            ->label('Harga Jual Maksimal')
                            ->numeric()
                            ->prefix('Rp')
                            ->helperText('Contoh: 5000000000 untuk 5 Miliar'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['min_harga_jual'],
                                fn (Builder $query, $price): Builder => $query->where('harga_jual', '>=', $price),
                            )
                            ->when(
                                $data['max_harga_jual'],
                                fn (Builder $query, $price): Builder => $query->where('harga_jual', '<=', $price),
                            );
                    }),

                Filter::make('harga_global')
                    ->form([
                        Forms\Components\TextInput::make('min_harga_global')
                            ->label('Harga Global Minimal')
                            ->numeric()
                            ->prefix('Rp')
                            ->helperText('Contoh: 500000000 untuk 500 Juta'),
                        Forms\Components\TextInput::make('max_harga_global')
                            ->label('Harga Global Maksimal')
                            ->numeric()
                            ->prefix('Rp')
                            ->helperText('Contoh: 10000000000 untuk 10 Miliar'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if ($query->getConnection()->getDriverName() === 'sqlite') {
                            // Use the generated numeric value: integer SQL division
                            // truncates cents and disagrees with public price filters.
                            return $query
                                ->when($data['min_harga_global'] ?? null, fn (Builder $query, $price): Builder => $query->where('harga_global', '>=', $price))
                                ->when($data['max_harga_global'] ?? null, fn (Builder $query, $price): Builder => $query->where('harga_global', '<=', $price));
                        }

                        return $query
                            ->when(
                                $data['min_harga_global'] ?? $data['max_harga_global'],
                                function (Builder $query) use ($data): Builder {
                                    return $query->where(function ($q) use ($data) {
                                        // For 'are' type: calculate global price
                                        $q->where(function ($subQ) use ($data) {
                                            $subQ->where('harga_per', 'are');
                                            if ($data['min_harga_global']) {
                                                $subQ->whereRaw('(harga_jual * luas_tanah / 100) >= ?', [$data['min_harga_global']]);
                                            }
                                            if ($data['max_harga_global']) {
                                                $subQ->whereRaw('(harga_jual * luas_tanah / 100) <= ?', [$data['max_harga_global']]);
                                            }
                                        })
                                        // For 'global' type: use harga_jual directly
                                        ->orWhere(function ($subQ) use ($data) {
                                            $subQ->where('harga_per', 'global');
                                            if ($data['min_harga_global']) {
                                                $subQ->where('harga_jual', '>=', $data['min_harga_global']);
                                            }
                                            if ($data['max_harga_global']) {
                                                $subQ->where('harga_jual', '<=', $data['max_harga_global']);
                                            }
                                        });
                                    });
                                }
                            );
                    }),

                Filter::make('luas_tanah')
                    ->form([
                        Forms\Components\TextInput::make('min_luas_tanah')
                            ->label('Luas Tanah Minimal (m²)')
                            ->numeric()
                            ->suffix('m²'),
                        Forms\Components\TextInput::make('max_luas_tanah')
                            ->label('Luas Tanah Maksimal (m²)')
                            ->numeric()
                            ->suffix('m²'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['min_luas_tanah'],
                                fn (Builder $query, $area): Builder => $query->where('luas_tanah', '>=', $area),
                            )
                            ->when(
                                $data['max_luas_tanah'],
                                fn (Builder $query, $area): Builder => $query->where('luas_tanah', '<=', $area),
                            );
                    }),

                Filter::make('jumlah_kamar')
                    ->form([
                        Forms\Components\TextInput::make('min_kamar')
                            ->label('Kamar Tidur Minimal')
                            ->numeric(),
                        Forms\Components\TextInput::make('max_kamar')
                            ->label('Kamar Tidur Maksimal')
                            ->numeric(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['min_kamar'],
                                fn (Builder $query, $rooms): Builder => $query->where('jumlah_kamar', '>=', $rooms),
                            )
                            ->when(
                                $data['max_kamar'],
                                fn (Builder $query, $rooms): Builder => $query->where('jumlah_kamar', '<=', $rooms),
                            );
                    }),

                Filter::make('jumlah_kamar_mandi')
                    ->form([
                        Forms\Components\TextInput::make('min_kamar_mandi')
                            ->label('Kamar Mandi Minimal')
                            ->numeric(),
                        Forms\Components\TextInput::make('max_kamar_mandi')
                            ->label('Kamar Mandi Maksimal')
                            ->numeric(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['min_kamar_mandi'],
                                fn (Builder $query, $bathrooms): Builder => $query->where('jumlah_kamar_mandi', '>=', $bathrooms),
                            )
                            ->when(
                                $data['max_kamar_mandi'],
                                fn (Builder $query, $bathrooms): Builder => $query->where('jumlah_kamar_mandi', '<=', $bathrooms),
                            );
                    }),

                TernaryFilter::make('hook')
                    ->label('Hook')
                    ->placeholder('Semua')
                    ->trueLabel('Hook')
                    ->falseLabel('Bukan Hook'),

                TernaryFilter::make('posted_on_rumah123_at')
                    ->label('Rumah123')
                    ->placeholder('Semua')
                    ->trueLabel('Sudah diposting')
                    ->falseLabel('Belum diposting')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('posted_on_rumah123_at'),
                        false: fn (Builder $query) => $query->whereNull('posted_on_rumah123_at'),
                    ),

                TrashedFilter::make(),
            ])
            ->filtersFormColumns(3)
            ->recordActions([
                Action::make('exportSingleToRumah123')
                    ->label('Buat ZIP Rumah123')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->authorize(fn (Property $record): bool => auth()->user()?->role === 'Admin'
                        && $record->status === 'Published'
                        && $record->posted_on_rumah123_at === null)
                    ->visible(fn (Property $record): bool => auth()->user()?->role === 'Admin'
                        && $record->status === 'Published'
                        && $record->posted_on_rumah123_at === null)
                    ->requiresConfirmation()
                    ->modalHeading(fn (Property $record): string => "Buat ZIP Rumah123 untuk Property #{$record->id}?")
                    ->modalDescription(fn (Property $record): string => "Akan membuat ZIP baru hanya untuk ‘{$record->title}’ dan issue GitHub baru. Data properti maupun listing Rumah123 tidak diubah.")
                    ->modalSubmitActionLabel('Antrekan ekspor')
                    ->action(function (Property $record): void {
                        abort_unless(auth()->user()?->role === 'Admin', 403);

                        $record->refresh();
                        abort_unless(
                            $record->status === 'Published' && $record->posted_on_rumah123_at === null,
                            409,
                        );

                        GenerateRumah123Export::dispatch(
                            propertyId: $record->id,
                            requestedByUserId: auth()->id(),
                        );

                        Notification::make()
                            ->title('Ekspor ZIP Rumah123 diantrekan')
                            ->body("Ekspor satu properti (#{$record->id}) dijadwalkan.")
                            ->success()
                            ->send();
                    }),
                Action::make('downloadSingleToRumah123')
                    ->label('Unduh ZIP Rumah123')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('primary')
                    ->authorize(fn (Property $record): bool => auth()->user()?->role === 'Admin'
                        && $record->status === 'Published'
                        && $record->posted_on_rumah123_at === null)
                    ->visible(fn (Property $record): bool => auth()->user()?->role === 'Admin'
                        && $record->status === 'Published'
                        && $record->posted_on_rumah123_at === null)
                    ->url(fn (Property $record): string => route('properties.rumah123-export.download', [
                        'property' => $record,
                    ])),
                ViewAction::make(),
                EditAction::make()->visible(fn (): bool => auth()->user()?->role === 'Admin'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()?->role === 'Admin'),
                    ForceDeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()?->role === 'Admin'),
                    RestoreBulkAction::make()
                        ->visible(fn (): bool => auth()->user()?->role === 'Admin'),
                ]),
            ]);
    }
}
