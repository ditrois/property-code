<?php

namespace App\Filament\Resources\Audios\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\Audios\AudioResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAudio extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = AudioResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
