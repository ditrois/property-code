<?php

namespace App\Filament\Resources\AuctionDeals\Pages;

use App\Filament\Resources\AuctionDeals\AuctionDealResource;
use App\Models\Auction;
use Filament\Resources\Pages\CreateRecord;

class CreateAuctionDeal extends CreateRecord
{
    protected static string $resource = AuctionDealResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->prefillFromQuery($data);
    }

    protected function fillForm(): void
    {
        $data = $this->prefillFromQuery([]);
        $this->form->fill($data);
    }

    protected function prefillFromQuery(array $data): array
    {
        $auctionId = request()->query('auction_id');
        if ($auctionId && $auction = Auction::find($auctionId)) {
            $data['auction_id'] = $auction->id;
            // A starting point only; the real ceiling comes from the agreement.
            $data['max_bid_amount'] = (int) $auction->harga_limit;
        }
        $data['agent_user_id'] = $data['agent_user_id'] ?? auth()->id();
        $data['commission_rate'] = $data['commission_rate'] ?? (float) config('lelang.commission_rate', 0.05);
        $data['upfront_fee_amount'] = $data['upfront_fee_amount'] ?? (int) config('lelang.upfront_fee_default', 1_000_000);

        return $data;
    }
}
