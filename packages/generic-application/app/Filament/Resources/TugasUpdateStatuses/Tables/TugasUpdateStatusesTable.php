<?php

namespace App\Filament\Resources\TugasUpdateStatuses\Tables;

use App\Filament\Actions\ConfirmPropertyAvailabilityAction;
use App\Models\Property;
use App\Models\User;
use App\Services\PropertyAvailabilityConfirmation;
use App\Services\StatusUpdateQueue;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TugasUpdateStatusesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(StatusUpdateQueue::query())
            ->columns([
                TextColumn::make('title')
                    ->label('Judul Properti')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('lister.name')
                    ->label('Property Lister')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('people')
                    ->label('Orang Terkait')
                    ->formatStateUsing(function ($record) {
                        if ($record->people->isEmpty()) {
                            return '-';
                        }

                        return $record->people->pluck('name')->join(', ');
                    })
                    ->wrap(),

                TextColumn::make('status_updated_at')
                    ->label('Terakhir Diperbarui')
                    ->dateTime()
                    ->since()
                    ->sortable()
                    ->placeholder(fn ($record) => $record->created_at->diffForHumans()),

                TextColumn::make('delay_status')
                    ->label('Status')
                    ->state(function ($record) {
                        $date = $record->status_updated_at ?? $record->created_at;
                        $daysLate = round(now()->diffInDays($date, true)) - StatusUpdateQueue::thresholdDays($record->priority);

                        return "Terlambat {$daysLate} Hari";
                    })
                    ->badge()
                    ->color(function ($record) {
                        $date = $record->status_updated_at ?? $record->created_at;
                        $daysLate = round(now()->diffInDays($date, true)) - StatusUpdateQueue::thresholdDays($record->priority);

                        if ($daysLate >= 7) {
                            return 'danger';
                        }

                        return 'gray';
                    }),
            ])
            ->filters([
                SelectFilter::make('property_lister_id')
                    ->label('Property Lister')
                    ->options(function () {
                        return User::orderBy('name')
                            ->pluck('name', 'id')
                            ->toArray();
                    })
                    ->searchable()
                    ->preload(),
            ])
            ->recordUrl(fn (Property $record) => route('filament.dashboard.resources.properties.view', ['record' => $record, 'from' => 'tugas-update-status']))
            ->actions([
                ConfirmPropertyAvailabilityAction::make(),

                Action::make('sudah_laku')
                    ->label('Sudah Laku')
                    ->button()
                    ->color('primary')
                    ->action(function (Property $record, PropertyAvailabilityConfirmation $confirmation) {
                        $confirmation->confirmUnavailable($record, auth()->user(), 'Sold');
                        // Filament::notify('success', 'Status properti diperbarui menjadi Sudah Laku');
                    }),

                Action::make('batal_dijual')
                    ->label('Batal Dijual')
                    ->button()
                    ->color('danger')
                    ->action(function (Property $record, PropertyAvailabilityConfirmation $confirmation) {
                        $confirmation->confirmUnavailable($record, auth()->user(), 'Cancel');
                        // Filament::notify('success', 'Status properti diperbarui menjadi Batal Dijual');
                    }),

                Action::make('lihat_properti')
                    ->label('Lihat Properti')
                    ->button()
                    ->color('secondary')
                    ->url(fn (Property $record) => route('filament.dashboard.resources.properties.view', ['record' => $record, 'from' => 'tugas-update-status']))
                    ->openUrlInNewTab(),
            ])
            ->bulkActions([
                // Bulk actions if needed
            ]);
    }
}
