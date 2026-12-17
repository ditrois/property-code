<?php

namespace App\Filament\Resources\TugasPostingRumah123\Tables;

use App\Contracts\StaffGuidance;
use App\Models\Property;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TugasPostingRumah123Table
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Judul Properti')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Property $record): ?string => $record->location?->full_path)
                    ->wrap(),

                TextColumn::make('lister.name')
                    ->label('Property Lister')
                    ->placeholder('-')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->sortable(),

                TextColumn::make('harga_global')
                    ->label('Harga')
                    ->state(fn (Property $record): string => 'Rp '.number_format(
                        (float) ($record->harga_global ?? $record->harga_jual ?? 0),
                        0,
                        ',',
                        '.'
                    ))
                    ->sortable(),

                TextColumn::make('location.rumah123_code')
                    ->label('Kode Rumah123')
                    ->badge()
                    ->color('gray')
                    ->placeholder('belum dipetakan'),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'asc')
            ->recordUrl(fn (Property $record): string => route(
                'filament.dashboard.resources.properties.view',
                ['record' => $record]
            ))
            ->recordActions([
                Action::make('posted')
                    ->label('Posted')
                    ->icon('heroicon-m-check-circle')
                    ->button()
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Tandai sudah diposting ke Rumah123?')
                    ->modalDescription(fn (): string => 'Properti ini akan ditandai sudah diposting dan tidak akan muncul lagi di daftar tugas ini. '.app(StaffGuidance::class)->rumah123Upload().' Marker Posted tidak mengaktifkan setting portal dan bukan bukti renewal; catat kendala terpisah sebelum menutup issue.')
                    ->action(function (Property $record): void {
                        $record->update(['posted_on_rumah123_at' => now()]);

                        Notification::make()
                            ->title('Ditandai sudah diposting ke Rumah123')
                            ->success()
                            ->send();
                    }),

                Action::make('lihat')
                    ->label('Lihat')
                    ->icon('heroicon-m-eye')
                    ->button()
                    ->color('gray')
                    ->url(fn (Property $record): string => route(
                        'filament.dashboard.resources.properties.view',
                        ['record' => $record]
                    ))
                    ->openUrlInNewTab(),
            ])
            ->emptyStateHeading('Tidak ada properti yang perlu diposting')
            ->emptyStateDescription('Semua properti Published sudah ditandai diposting ke Rumah123.');
    }
}
