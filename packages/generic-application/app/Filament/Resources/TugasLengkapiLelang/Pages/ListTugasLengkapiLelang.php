<?php

namespace App\Filament\Resources\TugasLengkapiLelang\Pages;

use App\Filament\Resources\TugasLengkapiLelang\TugasLengkapiLelangResource;
use Filament\Resources\Pages\ListRecords;

class ListTugasLengkapiLelang extends ListRecords
{
    protected static string $resource = TugasLengkapiLelangResource::class;

    /** Nothing to create here: the lots arrive from the sync. */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
