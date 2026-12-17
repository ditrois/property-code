<?php

namespace App\Filament\Concerns;

use Filament\Notifications\Notification;

trait HasSavedNotification
{
    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title($this->getSavedNotificationTitle() ?? 'Data berhasil disimpan');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Data berhasil disimpan';
    }
}
