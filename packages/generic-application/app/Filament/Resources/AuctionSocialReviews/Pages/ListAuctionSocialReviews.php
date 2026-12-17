<?php

namespace App\Filament\Resources\AuctionSocialReviews\Pages;

use App\Filament\Resources\AuctionSocialReviews\AuctionSocialReviewResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListAuctionSocialReviews extends ListRecords
{
    protected static string $resource = AuctionSocialReviewResource::class;

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Belum diverifikasi')->modifyQueryUsing(fn ($query) => $query->where('status', 'active')->where('social_review_status', 'pending')),
            'approved' => Tab::make('Disetujui')->modifyQueryUsing(fn ($query) => $query->where('status', 'active')->where('social_review_status', 'approved')),
            'blocked' => Tab::make('Jangan posting')->modifyQueryUsing(fn ($query) => $query->where('social_review_status', 'blocked')),
            'cleanup' => Tab::make('Pembatalan / penarikan perlu ditinjau')->modifyQueryUsing(fn ($query) => $query->whereIn('social_cleanup_status', ['pending', 'error', 'manual_required'])),
            'all' => Tab::make('Semua'),
        ];
    }
}
