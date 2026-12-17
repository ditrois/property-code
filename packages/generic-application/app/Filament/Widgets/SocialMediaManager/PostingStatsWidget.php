<?php

namespace App\Filament\Widgets\SocialMediaManager;

use App\Filament\Resources\TugasPostings\TugasPostingResource;
use App\Models\SocialMediaPost;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PostingStatsWidget extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role === 'Social Media Manager';
    }

    protected function getStats(): array
    {
        $userId = auth()->id();

        $queueRemaining = TugasPostingResource::getEloquentQuery()->count();

        $myThisWeek = SocialMediaPost::where('created_by', $userId)
            ->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->count();

        $myThisMonth = SocialMediaPost::where('created_by', $userId)
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->count();

        return [
            Stat::make('Tugas Posting Sisa', (string) $queueRemaining)
                ->description('Listing menunggu diposting minggu ini')
                ->color($queueRemaining > 0 ? 'danger' : 'success')
                ->url(url('/dashboard/tugas-postings')),

            Stat::make('Posting Saya Minggu Ini', (string) $myThisWeek)
                ->description('Total posting yang Anda buat minggu ini')
                ->color('primary'),

            Stat::make('Posting Saya Bulan Ini', (string) $myThisMonth)
                ->description('Total posting Anda di ' . now()->format('M Y'))
                ->color('info'),
        ];
    }
}
