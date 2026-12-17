<?php

namespace App\Filament\Widgets\SocialMediaManager;

use App\Models\BufferAccount;
use App\Models\Property;
use App\Models\SocialMediaPost;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PipelineStatsWidget extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role === 'Social Media Manager';
    }

    protected function getStats(): array
    {
        $newListings = Property::query()
            ->where('status', 'Published')
            ->where('verified_at', '>=', now()->startOfWeek())
            ->count();

        $activeAccounts = BufferAccount::where('is_active', true)->count();

        $teamPostsThisWeek = SocialMediaPost::query()
            ->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->count();

        return [
            Stat::make('Properti Baru Minggu Ini', (string) $newListings)
                ->description('Listing baru yang siap diposting')
                ->color($newListings > 0 ? 'success' : 'gray')
                ->url(url('/dashboard/properties')),

            Stat::make('Akun Buffer Aktif', (string) $activeAccounts)
                ->description('Akun autoposting melalui Buffer')
                ->url(url('/dashboard/buffer-accounts'))
                ->color($activeAccounts > 0 ? 'primary' : 'danger'),

            Stat::make('Posting Tim Minggu Ini', (string) $teamPostsThisWeek)
                ->description('Total posting seluruh tim minggu ini')
                ->color('info'),
        ];
    }
}
