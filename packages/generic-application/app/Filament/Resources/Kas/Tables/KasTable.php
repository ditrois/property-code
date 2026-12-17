<?php

namespace App\Filament\Resources\Kas\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class KasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('transaction_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'income' => 'success',
                        'expense' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'income' => 'Pendapatan',
                        'expense' => 'Pengeluaran',
                        default => $state,
                    })
                    ->sortable(),

                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->searchable()
                    ->limit(50),

                TextColumn::make('category')
                    ->label('Kategori')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'commission' => 'Komisi',
                        'profit_sharing' => 'Bagi Hasil',
                        'other' => 'Lainnya',
                        default => '-',
                    })
                    ->sortable(),

                TextColumn::make('kasUnit.name')
                    ->label('Unit Kas')
                    ->sortable(),

                TextColumn::make('amount')
                    ->label('Jumlah')
                    ->money('IDR')
                    ->sortable()
                    ->color(fn (string $state, $record): string => $record->type === 'income' ? 'success' : 'danger'
                    ),

                TextColumn::make('transaction.property.title')
                    ->label('Transaksi')
                    ->limit(30)
                    ->default('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('createdBy.name')
                    ->label('Dibuat Oleh')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tipe')
                    ->options([
                        'income' => 'Pendapatan',
                        'expense' => 'Pengeluaran',
                    ]),

                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options([
                        'commission' => 'Komisi',
                        'profit_sharing' => 'Bagi Hasil',
                        'other' => 'Lainnya',
                    ]),

                SelectFilter::make('kas_unit_id')
                    ->label('Unit Kas')
                    ->relationship('kasUnit', 'name')
                    ->searchable()
                    ->preload(),

                Filter::make('transaction_date')
                    ->form([
                        // Wrap the two pickers in a Grid so they render
                        // side-by-side instead of stacking. Default filter
                        // form layout is single-column.
                        Grid::make(2)
                            ->schema([
                                DatePicker::make('from')
                                    ->label('Dari Tanggal'),
                                DatePicker::make('until')
                                    ->label('Sampai Tanggal'),
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('transaction_date', '>=', $date),
                            )
                            ->when(
                                $data['until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('transaction_date', '<=', $date),
                            );
                    }),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('transaction_date', 'desc');
    }
}
