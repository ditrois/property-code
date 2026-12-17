<?php

namespace App\Filament\Resources\SocialMedia\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\SocialMedia\SocialMediaResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditSocialMedia extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = SocialMediaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
