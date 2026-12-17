<?php

namespace App\Filament\Resources\TugasLokasiBagikan\Tables;

use App\Filament\Resources\Properties\PropertyResource;
use App\Models\Property;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TugasLokasiBagikanTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Properti')
                    ->searchable()
                    ->wrap()
                    ->description(fn (Property $record): string => trim(implode(' • ', array_filter([
                        $record->type,
                        $record->location?->full_path,
                    ])))),
                TextColumn::make('lister.name')
                    ->label('Lister')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->recordActions([
                Action::make('setShareLocation')
                    ->label('Atur Titik Buyer')
                    ->icon('heroicon-o-map-pin')
                    ->button()
                    ->modalHeading(fn (Property $record): string => 'Titik Lokasi Buyer — '.$record->title)
                    ->modalDescription('Masukkan titik temu yang aman untuk dibagikan kepada buyer, bukan lokasi asli properti.')
                    ->schema([
                        TextInput::make('link_gmaps_share')
                            ->label('Link Google Maps untuk Buyer')
                            ->url()
                            ->required()
                            ->maxLength(2048),
                        Checkbox::make('confirmed_safe')
                            ->label('Saya memastikan ini titik temu buyer, bukan lokasi asli properti.')
                            ->accepted()
                            ->required(),
                    ])
                    ->action(function (Property $record, array $data): void {
                        abort_unless(
                            PropertyResource::canEdit($record)
                            && $record->status === 'Published'
                            && blank($record->link_gmaps_share),
                            403,
                        );

                        if (! ($data['confirmed_safe'] ?? false)) {
                            Notification::make()
                                ->title('Konfirmasi titik lokasi buyer belum diberikan')
                                ->warning()
                                ->send();

                            return;
                        }

                        if ($data['link_gmaps_share'] === $record->link_gmaps) {
                            Notification::make()
                                ->title('Titik lokasi buyer harus berbeda dari lokasi asli')
                                ->warning()
                                ->send();

                            return;
                        }

                        if (! $record->update(['link_gmaps_share' => $data['link_gmaps_share']])) {
                            Notification::make()
                                ->title('Titik lokasi buyer gagal disimpan')
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Titik lokasi buyer disimpan')
                            ->success()
                            ->send();
                    }),
            ])
            ->emptyStateHeading('Semua properti published sudah punya titik lokasi buyer')
            ->emptyStateDescription('Titik lokasi buyer dapat berbeda dari lokasi asli properti.')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
