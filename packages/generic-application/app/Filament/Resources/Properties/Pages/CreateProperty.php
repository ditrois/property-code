<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use App\Support\PropertyPrimaryImage;
use Filament\Resources\Pages\CreateRecord;

class CreateProperty extends CreateRecord
{
    protected static string $resource = PropertyResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (auth()->user()?->role === 'Promotor') {
            unset($data['link_gmaps_share']);
        }

        $data = PropertyPrimaryImage::applySelection($data);

        // New listings from non-admin users always start as Draft and must
        // be verified by an Admin before going live.
        if (auth()->user()?->role !== 'Admin') {
            $data['status'] = 'Draft';
            $data['verified_at'] = null;
        }

        return $data;
    }
}
