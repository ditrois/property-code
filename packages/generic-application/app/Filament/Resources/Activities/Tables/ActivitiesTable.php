<?php

namespace App\Filament\Resources\Activities\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ActivitiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->sortable()
                    ->toggleable()
                    ->label('ID'),

                Tables\Columns\TextColumn::make('log_name')
                    ->sortable()
                    ->searchable()
                    ->label('Log'),

                Tables\Columns\TextColumn::make('description')
                    ->sortable()
                    ->searchable()
                    ->wrap()
                    ->label('Description'),

                Tables\Columns\TextColumn::make('causer.name')
                    ->label('Causer')
                    ->sortable()
                    ->searchable()
                    ->getStateUsing(fn (?Model $record) => $record?->causer?->name ?? '-'),

                Tables\Columns\TextColumn::make('subject_type')
                    ->label('Subject Type')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->label('Created At'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('log_name')
                    ->options(fn () => \Spatie\Activitylog\Models\Activity::query()
                        ->distinct()
                        ->pluck('log_name', 'log_name')
                        ->filter()
                        ->toArray()
                    )
                    ->label('Log Type'),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(false), // prevent accidental log deletions
                ]),
            ]);
    }
}
