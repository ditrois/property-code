<?php

namespace App\Filament\Resources\TugasLokasiBagikan\Pages;

use App\Filament\Resources\TugasLokasiBagikan\TugasLokasiBagikanResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListTugasLokasiBagikan extends ListRecords
{
    protected static string $resource = TugasLokasiBagikanResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getTableQuery(): ?Builder
    {
        return TugasLokasiBagikanResource::pendingQuery();
    }
}
