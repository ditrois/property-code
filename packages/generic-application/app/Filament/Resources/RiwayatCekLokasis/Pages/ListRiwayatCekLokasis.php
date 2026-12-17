<?php

namespace App\Filament\Resources\RiwayatCekLokasis\Pages;

use App\Filament\Resources\RiwayatCekLokasis\RiwayatCekLokasiResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRiwayatCekLokasis extends ListRecords
{
    protected static string $resource = RiwayatCekLokasiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
