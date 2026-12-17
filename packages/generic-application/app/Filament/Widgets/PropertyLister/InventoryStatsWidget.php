<?php

namespace App\Filament\Widgets\PropertyLister;

use App\Filament\Resources\TugasPostings\TugasPostingResource;
use App\Models\Property;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InventoryStatsWidget extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role === 'Property Lister';
    }

    protected function getStats(): array
    {
        $userId = auth()->id();

        $published = Property::where('property_lister_id', $userId)
            ->where('status', 'Published')
            ->count();

        $draft = Property::where('property_lister_id', $userId)
            ->where('status', 'Draft')
            ->count();

        $postingQueue = TugasPostingResource::getEloquentQuery()->count();

        return [
            Stat::make('Properti Saya — Published', (string) $published)
                ->description('Listing aktif yang Anda kelola')
                ->color('success')
                ->url(url('/dashboard/properties?tableFilters[status][value]=Published')),

            Stat::make('Properti Saya — Draft', (string) $draft)
                ->description('Menunggu verifikasi Admin sebelum tayang')
                ->color($draft > 0 ? 'warning' : 'gray')
                ->url(url('/dashboard/properties?tableFilters[status][value]=Draft')),

            Stat::make('Tugas Posting Sisa', (string) $postingQueue)
                ->description('Listing menunggu diposting minggu ini')
                ->color($postingQueue > 0 ? 'danger' : 'success')
                ->url(url('/dashboard/tugas-postings')),
        ];
    }
}
