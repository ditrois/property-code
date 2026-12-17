<?php

namespace App\Filament\Resources\BufferAccounts\Pages;

use App\Filament\Resources\BufferAccounts\BufferAccountResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBufferAccount extends CreateRecord
{
    protected static string $resource = BufferAccountResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Default the owning user to whoever is creating the account.
        $data['user_id'] = $data['user_id'] ?? auth()->id();
        $data['connected_at'] = $data['connected_at'] ?? now();
        return $data;
    }
}
