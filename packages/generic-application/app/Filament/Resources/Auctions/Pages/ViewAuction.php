<?php

namespace App\Filament\Resources\Auctions\Pages;

use App\Filament\Actions\AuctionSocialReviewActions;
use App\Filament\Resources\AuctionDeals\AuctionDealResource;
use App\Filament\Resources\Auctions\AuctionResource;
use App\Models\Auction;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAuction extends ViewRecord
{
    protected static string $resource = AuctionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...AuctionSocialReviewActions::all(),
            EditAction::make()->visible(fn () => auth()->user()?->role === 'Admin'),
        ];
    }
}
