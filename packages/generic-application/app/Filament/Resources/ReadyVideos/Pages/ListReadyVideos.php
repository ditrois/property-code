<?php

namespace App\Filament\Resources\ReadyVideos\Pages;

use App\Filament\Resources\ReadyVideos\ReadyVideoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReadyVideos extends ListRecords
{
    protected static string $resource = ReadyVideoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
