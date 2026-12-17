<?php

namespace App\Filament\Resources\TugasUpdateStatuses\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\TugasUpdateStatuses\TugasUpdateStatusResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTugasUpdateStatus extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = TugasUpdateStatusResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
