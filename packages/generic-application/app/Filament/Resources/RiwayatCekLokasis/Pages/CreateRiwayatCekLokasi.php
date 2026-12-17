<?php

namespace App\Filament\Resources\RiwayatCekLokasis\Pages;

use App\Filament\Resources\RiwayatCekLokasis\RiwayatCekLokasiResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRiwayatCekLokasi extends CreateRecord
{
    protected static string $resource = RiwayatCekLokasiResource::class;

    protected function fillForm(): void
    {
        $data = [];

        if ($buyerId = request()->query('buyer_id')) {
            $data['buyer_id'] = (int) $buyerId;
        }
        if ($propertyId = request()->query('property_id')) {
            $data['property_id'] = (int) $propertyId;
        }

        $this->form->fill($data);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['cek_at'])) {
            $data['cek_at'] = now();
        }
        if (empty($data['created_by']) && auth()->check()) {
            $data['created_by'] = auth()->id();
        }

        return $data;
    }
}
