<?php

namespace App\Filament\Resources\People\Pages;

use App\Contracts\BuyerMatchQueue;
use App\Filament\Resources\People\PeopleResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePeople extends CreateRecord
{
    protected static string $resource = PeopleResource::class;

    protected function afterCreate(): void
    {
        if ($this->record->category !== 'Buyer' || ! $this->record->isSearchingForProperty()) {
            return;
        }

        app(BuyerMatchQueue::class)->queueNewBuyer($this->record->id);
    }
}
