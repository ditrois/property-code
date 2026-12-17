<?php

namespace App\Filament\Resources\TugasPostings\Widgets;

use App\Models\Property;
use App\Models\SocialMediaPost;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Url;

class TugasPostingStats extends BaseWidget
{
    #[Url]
    public ?string $activeTab = null;

    protected function getStats(): array
    {
        $user = auth()->user();

        // Resolve which user the stats are for: an Admin's tab overrides;
        // otherwise we always show the current user's numbers.
        $selectedUserId = $user->id;

        if ($user->role === 'Admin' && $this->activeTab && str_starts_with($this->activeTab, 'user_')) {
            $selectedUserId = (int) str_replace('user_', '', $this->activeTab);
        } elseif ($user->role === 'Admin' && $this->activeTab === 'all') {
            $selectedUserId = null;
        }

        // Stats track the number of distinct Published properties so the
        // 'Harus Posting' counters match the property count in the table
        // below. The priority cadence still governs which properties stay
        // in the queue — see TugasPostingResource::applyPriorityQuotaFilter.
        $weeklyTarget = Property::where('status', 'Published')->count();

        $postedThisWeekQuery = SocialMediaPost::query()
            ->whereHas('property', fn ($q) => $q->where('status', 'Published'))
            ->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);

        $postedTodayQuery = SocialMediaPost::query()
            ->whereHas('property', fn ($q) => $q->where('status', 'Published'))
            ->whereDate('created_at', today());

        $postedThisWeekBeforeTodayQuery = SocialMediaPost::query()
            ->whereHas('property', fn ($q) => $q->where('status', 'Published'))
            ->whereBetween('created_at', [now()->startOfWeek(), now()->startOfDay()]);

        if ($selectedUserId !== null) {
            $postedThisWeekQuery->where('created_by', $selectedUserId);
            $postedTodayQuery->where('created_by', $selectedUserId);
            $postedThisWeekBeforeTodayQuery->where('created_by', $selectedUserId);
        }

        $postedThisWeek = $postedThisWeekQuery->count();
        $postedToday = $postedTodayQuery->count();
        $postedThisWeekBeforeToday = $postedThisWeekBeforeTodayQuery->count();

        $toPostThisWeek = max(0, $weeklyTarget - $postedThisWeek);

        // "Catch up if behind" daily distribution across 5 working days.
        $dayOfWeek = (int) date('N');
        if ($dayOfWeek <= 3) {
            $toPostToday = $weeklyTarget > 0 ? (int) ceil($weeklyTarget / 5) : 0;
        } else {
            $remainingDays = 7 - $dayOfWeek + 1;
            $remainingProperties = max($weeklyTarget - $postedThisWeekBeforeToday, 0);
            $firstOption = $weeklyTarget > 0 ? (int) ceil($weeklyTarget / 5) : 0;
            $secondOption = $remainingDays > 0 ? (int) ceil($remainingProperties / $remainingDays) : 0;
            $toPostToday = max($firstOption, $secondOption);
        }

        $remainingToday = max(0, $toPostToday - $postedToday);

        return [
            Stat::make('Harus Posting Hari Ini', $toPostToday)
                ->description("Baru diposting: {$postedToday} (Sisa: {$remainingToday})")
                ->color($remainingToday > 0 ? 'danger' : 'success'),

            Stat::make('Harus Posting Minggu Ini', $weeklyTarget)
                ->description("Baru diposting: {$postedThisWeek} (Sisa: {$toPostThisWeek})")
                ->color($toPostThisWeek > 0 ? 'warning' : 'success'),
        ];
    }

}
