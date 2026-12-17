<?php

declare(strict_types=1);

namespace App\BuildSafe;

use App\Filament\Resources\PropertyCategories\PropertyCategoryResource;
use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\Auctions\AuctionResource;
use App\Filament\Resources\BufferAccounts\BufferAccountResource;
use App\Filament\Resources\ReadyVideoCampaigns\ReadyVideoCampaignResource;
use App\Filament\Resources\ReadyVideoDeliveries\ReadyVideoDeliveryResource;
use App\Filament\Resources\ReadyVideos\ReadyVideoResource;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;

/** Only reviewed resources, never automatic discovery of private panels. */
final class BuildPanelProvider extends PanelProvider
{
    public function register(): void
    {
        parent::register();
        $this->app->singleton(FixtureStaffRuntime::class);
        $this->app->bind(\App\Contracts\BuyerMatchQueue::class, fn () => app(FixtureStaffRuntime::class));
        $this->app->bind(\App\Contracts\OwnerProfitPolicy::class, fn () => app(FixtureStaffRuntime::class));
        $this->app->bind(\App\Contracts\StaffGuidance::class, fn () => app(FixtureStaffRuntime::class));
        $this->app->bind(\App\Contracts\PublicMediaDefaults::class, fn () => app(FixtureStaffRuntime::class));
        $this->app->singleton(FixtureMarketplaceStaff::class);
        $this->app->bind(\App\Contracts\MarketplaceStaffRuntime::class, fn () => app(FixtureMarketplaceStaff::class));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel->default()->id('dashboard')->path('dashboard')->login()
            ->pages([\App\Filament\Pages\Dashboard::class, \App\Filament\Pages\LelangDashboard::class,
                \App\Filament\Pages\PublicSettings::class, \App\Filament\Pages\RumahpostIntegration::class,
                \App\Filament\Pages\TugasPostingFbMarketplace::class, \App\Filament\Pages\TugasUpdateFbMarketplace::class])
            ->resources([PropertyCategoryResource::class, LocationResource::class, FixturePropertyDocumentsResource::class,
                PropertyResource::class, AuctionResource::class, BufferAccountResource::class,
                ReadyVideoCampaignResource::class, ReadyVideoDeliveryResource::class, ReadyVideoResource::class,
                \App\Filament\Resources\People\PeopleResource::class,
                \App\Filament\Resources\Transactions\TransactionResource::class,
                \App\Filament\Resources\Kas\KasResource::class,
                \App\Filament\Resources\Users\UserResource::class,
                \App\Filament\Resources\Activities\ActivityResource::class,
                \App\Filament\Resources\Audios\AudioResource::class,
                \App\Filament\Resources\AuctionDeals\AuctionDealResource::class,
                \App\Filament\Resources\SocialMedia\SocialMediaResource::class,
                \App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource::class,
                \App\Filament\Resources\RiwayatCekLokasis\RiwayatCekLokasiResource::class,
                \App\Filament\Resources\TugasPostings\TugasPostingResource::class,
                \App\Filament\Resources\TugasLokasiBagikan\TugasLokasiBagikanResource::class,
                \App\Filament\Resources\TugasPostingRumah123\TugasPostingRumah123Resource::class,
                \App\Filament\Resources\TugasGambarUtama\TugasGambarUtamaResource::class,
                \App\Filament\Resources\AuctionSocialReviews\AuctionSocialReviewResource::class,
                \App\Filament\Resources\TugasUpdateStatuses\TugasUpdateStatusResource::class,
                \App\Filament\Resources\TugasLengkapiListing\TugasLengkapiListingResource::class,
                \App\Filament\Resources\BufferPosts\BufferPostResource::class,
                \App\Filament\Resources\TugasLengkapiLelang\TugasLengkapiLelangResource::class])
            ->middleware(['web', DisableBladeIconComponents::class, DispatchServingFilamentEvent::class])
            ->authMiddleware([Authenticate::class]);
    }
}
