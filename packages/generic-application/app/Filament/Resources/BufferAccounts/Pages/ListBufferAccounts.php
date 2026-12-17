<?php

namespace App\Filament\Resources\BufferAccounts\Pages;

use App\Filament\Resources\BufferAccounts\BufferAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBufferAccounts extends ListRecords
{
    protected static string $resource = BufferAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
