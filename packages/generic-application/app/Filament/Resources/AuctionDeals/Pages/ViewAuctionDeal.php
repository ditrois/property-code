<?php

namespace App\Filament\Resources\AuctionDeals\Pages;

use App\Filament\Resources\AuctionDeals\AuctionDealResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAuctionDeal extends ViewRecord
{
    protected static string $resource = AuctionDealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
