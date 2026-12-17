<?php

namespace App\Filament\Resources\AuctionDeals\Pages;

use App\Filament\Resources\AuctionDeals\AuctionDealResource;
use App\Models\AuctionDeal;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAuctionDeals extends ListRecords
{
    protected static string $resource = AuctionDealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        $openStatuses = [
            AuctionDeal::STATUS_LEAD,
            AuctionDeal::STATUS_FEE_PAID,
            AuctionDeal::STATUS_AGREEMENT_SIGNED,
            AuctionDeal::STATUS_BIDDING,
            AuctionDeal::STATUS_WON,
        ];

        return [
            'open' => Tab::make('Aktif')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $openStatuses)),

            'all' => Tab::make('Semua'),
            'won' => Tab::make('Menang')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', AuctionDeal::STATUS_WON)),
            'lost' => Tab::make('Kalah')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', AuctionDeal::STATUS_LOST)),
            'settled' => Tab::make('Selesai')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', AuctionDeal::STATUS_SETTLED)),
            'cancelled' => Tab::make('Batal')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', AuctionDeal::STATUS_CANCELLED)),
        ];
    }
}
