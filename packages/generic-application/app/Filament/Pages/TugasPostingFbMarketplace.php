<?php

namespace App\Filament\Pages;

use App\Contracts\MarketplaceStaffRuntime;
use App\Models\FbMarketplaceProperty;
use App\Models\Property;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\WithPagination;

class TugasPostingFbMarketplace extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-on-square';

    protected static ?string $navigationLabel = 'Tugas Posting FB Marketplace';

    protected static ?string $title = 'Tugas Posting FB Marketplace';

    protected static ?string $slug = 'tugas-posting-fb-marketplace';

    protected string $view = 'filament.pages.tugas-posting-fb-marketplace';

    public bool $showCompleted = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Tugas Saya';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function reconcileIssue(int $propertyId): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(FbMarketplaceProperty::where('property_id', $propertyId)->where('origin', 'new')->exists(), 422);
        app(MarketplaceStaffRuntime::class)->requestPropertyIssue($propertyId);
        Notification::make()->title('Rekonsiliasi marker issue diantrikan; tidak membuat ulang POST yang belum pasti')->info()->send();
    }

    public function properties()
    {
        abort_unless(static::canAccess(), 403);

        return Property::where('status', 'Published')
            ->when(! $this->showCompleted, fn ($q) => $q->where(function ($q) {
                foreach (array_keys(app(MarketplaceStaffRuntime::class)->profiles()) as $seller) {
                    $q->orWhereHas('fbMarketplaceListings', fn ($offers) => $offers->where('seller_id', (string) $seller)
                        ->whereNotIn('id', fn ($references) => $references->select('reference_id')->from('fb_marketplace_reference_links'))
                        ->where('status', 'active')->where('approval_verified', true), '<', 3);
                }
                // Keep an invalidated link visible even if three other real offers
                // already meet the target; no silent completion through raw counts.
                $q->orWhereExists(function ($links) {
                    $links->selectRaw('1')->from('fb_marketplace_reference_links as links')
                        ->join('fb_marketplace_listings as ref', 'ref.id', '=', 'links.reference_id')
                        ->join('fb_marketplace_listings as target', 'target.id', '=', 'links.marketplace_id')
                        ->whereColumn('links.property_id', 'properties.id')
                        ->where(fn ($invalid) => $invalid->whereColumn('ref.version', '!=', 'links.reference_version')
                            ->orWhere('ref.protected', true)->orWhere('target.protected', true)
                            ->orWhere('ref.status', '!=', 'unknown')->orWhere('ref.approval_verified', true)
                            ->orWhere('ref.legacy', true)->orWhereNotNull('ref.submitted_at')
                            ->orWhere(fn ($target) => $target->where('target.status', 'active')->where('target.approval_verified', false))
                            ->orWhereColumn('ref.property_id', '!=', 'links.property_id')
                            ->orWhereColumn('target.property_id', '!=', 'links.property_id')
                            ->orWhereColumn('ref.seller_id', '!=', 'links.seller_id')
                            ->orWhereColumn('target.seller_id', '!=', 'links.seller_id'));
                });
            }))->withExists(['fbMarketplaceListings as has_fb_history'])
            ->with(['fbMarketplaceListings' => fn ($q) => $q
                ->select(['id', 'property_id', 'seller_id', 'item_id', 'url', 'status', 'approval_verified', 'submitted_at',
                    'observed_at', 'evidence', 'legacy', 'protected'])])
            ->orderBy('has_fb_history')->latest('created_at')->orderByDesc('id')->paginate(20);
    }
}
