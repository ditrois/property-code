<?php

namespace App\Filament\Resources\RiwayatCekLokasis\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RiwayatCekLokasisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('cek_at', 'desc')
            ->columns([
                TextColumn::make('cek_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('buyer.name')
                    ->label('Buyer')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('property.title')
                    ->label('Property')
                    ->placeholder('-')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('note')
                    ->label('Catatan')
                    ->limit(60)
                    ->wrap(),
                TextColumn::make('creator.name')
                    ->label('Dibuat oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('buyer_id')
                    ->label('Buyer')
                    ->relationship('buyer', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('property_id')
                    ->label('Property')
                    ->relationship('property', 'title')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
