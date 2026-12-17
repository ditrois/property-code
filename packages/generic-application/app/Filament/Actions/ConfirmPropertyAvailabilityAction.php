<?php

namespace App\Filament\Actions;

use App\Models\Property;
use App\Services\PropertyAvailabilityConfirmation;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class ConfirmPropertyAvailabilityAction
{
    public static function make(): Action
    {
        return Action::make('masih_dijual')
            ->label('Masih Dijual')
            ->button()
            ->color('success')
            ->icon('heroicon-o-check-circle')
            ->authorize(fn (Property $record): bool => auth()->user()
                && PropertyAvailabilityConfirmation::canConfirm($record, auth()->user()))
            ->modalHeading('Konfirmasi properti masih dijual')
            ->modalDescription('Unggah bukti chat/komunikasi terbaru dengan orang terkait yang menyatakan properti ini masih dijual.')
            ->modalSubmitActionLabel('Simpan konfirmasi')
            ->schema([
                FileUpload::make('photos')
                    ->label('Foto bukti komunikasi')
                    ->helperText('Wajib minimal 1 foto (JPG, PNG, atau WebP; maksimal 10 foto, masing-masing 10 MB). Bukti disimpan privat, bukan di galeri publik properti.')
                    ->disk(media_disk_name('private'))
                    ->visibility('private')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->multiple()
                    ->required()
                    ->validationMessages(['required' => 'Tambahkan minimal 1 foto bukti komunikasi.'])
                    ->minFiles(1)
                    ->maxFiles(10)
                    ->maxSize(10240)
                    ->preventFilePathTampering()
                    ->storeFiles(false),
            ])
            ->action(function (Property $record, array $data, Schema $schema, PropertyAvailabilityConfirmation $confirmation): void {
                try {
                    $confirmation->confirm($record, auth()->user(), $data['photos'] ?? []);
                } catch (ValidationException $exception) {
                    $errors = [];
                    foreach ($exception->errors() as $field => $messages) {
                        $errors[$schema->getStatePath().'.'.$field] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }

                Notification::make()
                    ->title('Status diperbarui')
                    ->body('Bukti komunikasi tersimpan dan properti dikonfirmasi masih dijual.')
                    ->success()
                    ->send();
            });
    }
}
