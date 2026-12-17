<?php

namespace App\Filament\Resources\Kas\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\Kas\KasResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Filament\Actions\ViewAction;
use Filament\Actions\DeleteAction;

class EditKas extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = KasResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
