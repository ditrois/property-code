<?php

namespace App\Filament\Resources\People\Tables;

use App\Filament\Resources\Transactions\TransactionResource;
use App\Models\People;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PeopleTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(function ($query) {
                if (auth()->user()->role === 'Promotor') {
                    $query->where('created_by', auth()->id());
                }
                return $query;
            })
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('whatsapp_number')
                    ->searchable(),
                TextColumn::make('category')
                    ->badge(),
                TextColumn::make('property_interest')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('location_interest')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('min_budget')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('max_budget')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // SelectFilter::make('category')
                //     ->label('Kategori')
                //     ->options([
                //         'Buyer' => 'Buyer',
                //         'Broker' => 'Broker',
                //         'Developer' => 'Developer',
                //         'Bank' => 'Bank',
                //         'Owner' => 'Owner',
                //     ])
                //     ->searchable()
                //     ->preload(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('createTransaction')
                    ->label('Buat Transaksi')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (People $record) => $record->category === 'Buyer')
                    ->url(fn (People $record) => TransactionResource::getUrl('create', ['buyer_id' => $record->id])),
            ])
            ->bulkActions(
                auth()->user()->role === 'Promotor' 
                    ? [] 
                    : [
                        BulkActionGroup::make([
                            DeleteBulkAction::make(),
                            ForceDeleteBulkAction::make(),
                            RestoreBulkAction::make(),
                        ]),
                    ]
            );
    }
}
