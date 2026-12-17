<?php

namespace App\Filament\Resources\ReadyVideoCampaigns\Pages;

use App\Filament\Resources\ReadyVideoCampaigns\ReadyVideoCampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReadyVideoCampaigns extends ListRecords
{
    protected static string $resource = ReadyVideoCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
