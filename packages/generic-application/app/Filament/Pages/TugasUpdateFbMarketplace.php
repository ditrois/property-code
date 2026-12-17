<?php

namespace App\Filament\Pages;

use App\Contracts\MarketplaceStaffRuntime;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class TugasUpdateFbMarketplace extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $navigationLabel = 'Tugas Update FB Marketplace';

    protected static ?string $title = 'Tugas Update FB Marketplace';

    protected static ?string $slug = 'tugas-update-fb-marketplace';

    protected string $view = 'filament.pages.tugas-update-fb-marketplace';

    public bool $showBaselines = false;

    #[Locked]
    public ?array $historicalBaselinePreview = null;

    public function previewHistoricalBaselines(): void
    {
        abort_unless(static::canAccess(), 403);
        $plan = app(MarketplaceStaffRuntime::class)->previewHistoricalBaselines();
        $this->historicalBaselinePreview = array_diff_key($plan, ['candidates' => true]);
    }

    public function acceptHistoricalBaselines(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->historicalBaselinePreview) {
            throw ValidationException::withMessages(['historicalBaseline' => 'Preview terlebih dahulu; tidak ada acceptance otomatis.']);
        }
        $receipt = app(MarketplaceStaffRuntime::class)->acceptHistoricalBaselines($this->historicalBaselinePreview['fingerprint']);
        $this->historicalBaselinePreview = null;
        Notification::make()->title($receipt['count'].' baseline historis diterima; bukan approval/verifikasi Facebook')->success()->send();
    }

    public function historicalBaselineReceipt(): ?array
    {
        abort_unless(static::canAccess(), 403);
        $receipt = app(MarketplaceStaffRuntime::class)->historicalBaselineReceipt();

        return $receipt ? array_diff_key($receipt, ['listing_ids' => true]) : null;
    }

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

    public function work(): array
    {
        abort_unless(static::canAccess(), 403);

        return app(MarketplaceStaffRuntime::class)->updateWork($this->showBaselines);
    }
}
