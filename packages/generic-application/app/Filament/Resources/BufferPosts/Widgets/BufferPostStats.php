<?php

namespace App\Filament\Resources\BufferPosts\Widgets;

use App\Models\BufferPost;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BufferPostStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '10s';

    protected function getStats(): array
    {
        $start = now(config('app.timezone'))->startOfDay();
        $end = now(config('app.timezone'))->endOfDay();
        $today = BufferPost::query()->whereBetween('scheduled_at', [$start, $end]);

        $posted = (clone $today)->where('status', BufferPost::STATUS_POSTED)->count();
        $failed = (clone $today)->where('status', BufferPost::STATUS_FAILED)->count();
        $processing = (clone $today)->where('status', BufferPost::STATUS_PENDING)->whereNotNull('started_at')->count();
        $overdue = (clone $today)->where('status', BufferPost::STATUS_PENDING)->whereNull('started_at')->where('scheduled_at', '<', now())->count();

        return [
            Stat::make('Berhasil hari ini', $posted)->color('success'),
            Stat::make('Gagal hari ini', $failed)->color($failed > 0 ? 'danger' : 'gray'),
            Stat::make('Sedang diproses', $processing)->color('info'),
            Stat::make('Terlambat', $overdue)->color($overdue > 0 ? 'warning' : 'gray'),
        ];
    }
}
