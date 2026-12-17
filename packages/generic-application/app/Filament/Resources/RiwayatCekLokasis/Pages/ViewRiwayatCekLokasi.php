<?php

namespace App\Filament\Resources\RiwayatCekLokasis\Pages;

use App\Filament\Resources\RiwayatCekLokasis\RiwayatCekLokasiResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewRiwayatCekLokasi extends ViewRecord
{
    protected static string $resource = RiwayatCekLokasiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
