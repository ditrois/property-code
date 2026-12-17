<?php

namespace App\Filament\Resources\PropertyCategories\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\PropertyCategories\PropertyCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPropertyCategory extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = PropertyCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
