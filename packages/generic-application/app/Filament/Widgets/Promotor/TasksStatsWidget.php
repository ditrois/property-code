<?php

namespace App\Filament\Widgets\Promotor;

use App\Filament\Resources\TugasPostings\TugasPostingResource;
use App\Models\Property;
use App\Services\StatusUpdateQueue;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TasksStatsWidget extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role === 'Promotor';
    }

    protected function getStats(): array
    {
        $userId = auth()->id();

        $postingQueue = TugasPostingResource::getEloquentQuery()->count();
        $incompleteListings = $this->incompleteListingsCount($userId);
        $staleStatuses = $this->staleStatusCount($userId);

        return [
            Stat::make('Tugas Posting', (string) $postingQueue)
                ->description('Listing menunggu diposting minggu ini')
                ->color($postingQueue > 0 ? 'danger' : 'success')
                ->url(url('/dashboard/tugas-postings')),

            Stat::make('Listing Belum Lengkap', (string) $incompleteListings)
                ->description('Properti Anda dengan field wajib kosong')
                ->color($incompleteListings > 0 ? 'warning' : 'success')
                ->url(url('/dashboard/tugas-lengkapi-listing')),

            Stat::make('Status Perlu Diupdate', (string) $staleStatuses)
                ->description('High/Paid Endorse: 7 hari · Medium: 14 hari · Low: 30 hari')
                ->color($staleStatuses > 0 ? 'danger' : 'success')
                ->url(url('/dashboard/tugas-update-statuses')),
        ];
    }

    private function incompleteListingsCount(int $userId): int
    {
        return Property::query()
            ->where('status', 'Published')
            ->where('property_lister_id', $userId)
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('category_id', 3)
                        ->where('shm_not_provided', false)
                        ->where(function ($s) {
                            $s->whereNull('photo_shm')->orWhereJsonLength('photo_shm', 0);
                        });
                })
                    ->orWhere(function ($q) {
                        $q->whereNull('link_gmaps')->orWhere('link_gmaps', '');
                    })
                    ->orWhere(function ($q) {
                        $q->where('category_id', 3)
                            ->where('shm_not_provided', false)
                            ->where(function ($s) {
                                $s->whereNull('photo_zona')->orWhereJsonLength('photo_zona', 0);
                            });
                    })
                    ->orWhereDoesntHave('people')
                    ->orWhere(function ($q) {
                        $q->whereNull('komisi')->orWhere('komisi', '');
                    })
                    ->orWhere(function ($q) {
                        $q->whereNull('photos')->orWhereJsonLength('photos', '<', 3);
                    });
            })
            ->count();
    }

    private function staleStatusCount(int $userId): int
    {
        return StatusUpdateQueue::query()
            ->where('property_lister_id', $userId)
            ->count();
    }
}
