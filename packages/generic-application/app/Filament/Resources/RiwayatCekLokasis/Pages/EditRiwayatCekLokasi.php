<?php

namespace App\Filament\Resources\RiwayatCekLokasis\Pages;

use App\Filament\Resources\RiwayatCekLokasis\RiwayatCekLokasiResource;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditRiwayatCekLokasi extends EditRecord
{
    protected static string $resource = RiwayatCekLokasiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Riwayat cek lokasi berhasil disimpan');
    }
}
