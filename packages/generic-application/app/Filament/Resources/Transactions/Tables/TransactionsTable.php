<?php

namespace App\Filament\Resources\Transactions\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Forms;
use Illuminate\Database\Eloquent\Builder;
use App\Models\People;
use App\Models\Property;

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
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class TransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('buyer.name')
                    ->searchable(),
                TextColumn::make('notaris.name')
                    ->label('Notaris')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('property.title')
                    ->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'dalam_proses' => 'info',
                        'selesai' => 'success',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Pending',
                        'dalam_proses' => 'Dalam Proses',
                        'selesai' => 'Selesai',
                        default => ucfirst($state),
                    }),
                TextColumn::make('total_paid')
                    ->label('Komisi')
                    ->state(function ($record) {
                        $payments = $record->commission_payments ?? [];
                        $totalPaid = 0;
                        
                        if (is_array($payments) && !empty($payments)) {
                            foreach ($payments as $payment) {
                                if (isset($payment['amount'])) {
                                    $amount = is_numeric($payment['amount']) 
                                        ? (float) $payment['amount'] 
                                        : (float) str_replace([',', '.'], '', $payment['amount']);
                                    $totalPaid += $amount;
                                }
                            }
                        }
                        
                        return $totalPaid;
                    })
                    ->formatStateUsing(fn ($state) => format_price_idr($state))
                    ->description(function ($record) {
                        $estimated = $record->total_commission ?? 0;
                        return 'Perkiraan: Rp ' . format_price_idr($estimated);
                    }),
                TextColumn::make('created_at')
                    ->label('Deal Date')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'dalam_proses' => 'Dalam Proses',
                        'selesai' => 'Selesai',
                    ])
                    ->label('Status'),

                SelectFilter::make('buyer_id')
                    ->options(function () {
                        return People::all()->pluck('name', 'id');
                    })
                    ->searchable()
                    ->preload()
                    ->label('Buyer'),

                SelectFilter::make('notaris_id')
                    ->options(function () {
                        return People::where('category', 'Notaris')->pluck('name', 'id');
                    })
                    ->searchable()
                    ->preload()
                    ->label('Notaris'),

                SelectFilter::make('property_id')
                    ->options(function () {
                        return Property::all()->pluck('title', 'id');
                    })
                    ->searchable()
                    ->preload()
                    ->label('Property'),

                Filter::make('total_commission')
                    ->form([
                        Forms\Components\TextInput::make('min_commission')
                            ->label('Komisi Minimal')
                            ->numeric()
                            ->prefix('Rp'),
                        Forms\Components\TextInput::make('max_commission')
                            ->label('Komisi Maksimal')
                            ->numeric()
                            ->prefix('Rp'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['min_commission'],
                                fn (Builder $query, $amount): Builder => $query->where('total_commission', '>=', $amount),
                            )
                            ->when(
                                $data['max_commission'],
                                fn (Builder $query, $amount): Builder => $query->where('total_commission', '<=', $amount),
                            );
                    }),

                Filter::make('harga_deal_global')
                    ->form([
                        Forms\Components\TextInput::make('min_deal')
                            ->label('Harga Deal Minimal')
                            ->numeric()
                            ->prefix('Rp'),
                        Forms\Components\TextInput::make('max_deal')
                            ->label('Harga Deal Maksimal')
                            ->numeric()
                            ->prefix('Rp'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['min_deal'],
                                fn (Builder $query, $amount): Builder => $query->where('harga_deal_global', '>=', $amount),
                            )
                            ->when(
                                $data['max_deal'],
                                fn (Builder $query, $amount): Builder => $query->where('harga_deal_global', '<=', $amount),
                            );
                    }),

                Filter::make('created_at')
                    ->form([
                        Forms\Components\DatePicker::make('deal_from')
                            ->label('Deal Date From'),
                        Forms\Components\DatePicker::make('deal_until')
                            ->label('Deal Date Until'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['deal_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['deal_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),

                TrashedFilter::make(),
            ])
            ->filtersFormColumns(3)
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
