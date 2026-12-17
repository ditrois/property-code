<?php

namespace App\Filament\Resources\AuctionDeals\Pages;

use App\Filament\Resources\AuctionDeals\AuctionDealResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditAuctionDeal extends EditRecord
{
    protected static string $resource = AuctionDealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()->visible(fn () => auth()->user()?->role === 'Admin'),
        ];
    }
}
