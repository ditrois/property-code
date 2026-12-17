<?php

namespace App\Filament\Resources\TugasLengkapiListing\Pages;

use App\Filament\Resources\TugasLengkapiListing\TugasLengkapiListingResource;
use Filament\Resources\Pages\ListRecords;

class ListTugasLengkapiListing extends ListRecords
{
    protected static string $resource = TugasLengkapiListingResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
