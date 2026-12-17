<?php

namespace App\Filament\Resources\TugasPostings\Pages;

use App\Filament\Resources\TugasPostings\TugasPostingResource;
use App\Models\User;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Pagination\LengthAwarePaginator;

class ListTugasPostings extends ListRecords
{
    protected static string $resource = TugasPostingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Add any header actions if needed
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            \App\Filament\Resources\TugasPostings\Widgets\TugasPostingStats::class,
        ];
    }

    public function getTabs(): array
    {
        $user = auth()->user();

        if ($user->role !== 'Admin') {
            return [];
        }

        $managers = User::where('role', 'Social Media Manager')
            ->orderBy('name')
            ->get(['id', 'name']);

        $tabs = [
            'all' => Tab::make('Semua'),
        ];

        foreach ($managers as $manager) {
            $tabs['user_' . $manager->id] = Tab::make($manager->name)
                ->modifyQueryUsing(function (Builder $query) use ($manager) {
                    $query->withCount(['socialMediaPosts as user_post_count' => function ($q) use ($manager) {
                        $q->where('created_by', $manager->id);
                    }]);
                });
        }

        return $tabs;
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery();
        
        $user = auth()->user();
        
        // For Social Media Manager, apply their sorting logic
        if ($user->role === 'Social Media Manager') {
            return $this->applyUserSorting($query, $user);
        }
        
        return $query;
    }

    protected function paginateTableQuery(Builder $query): Paginator
    {
        $user = auth()->user();
        
        // Only apply duplication logic for Social Media Manager with random sorting
        if ($user->role === 'Social Media Manager' && $user->sorting_logic === 'random') {
            return $this->paginateWithDuplicates($query);
        }
        
        return parent::paginateTableQuery($query);
    }

    protected function paginateWithDuplicates(Builder $query): Paginator
    {
        $user = auth()->user();
        
        // Check if we need to re-randomize (every 7 days)
        if (!$user->sorting_randomized_at || $user->sorting_randomized_at->diffInDays(now()) >= 7) {
            $user->update(['sorting_randomized_at' => now()]);
        }
        
        // Use a consistent seed based on the week
        $weekNumber = $user->sorting_randomized_at->weekOfYear;
        $year = $user->sorting_randomized_at->year;
        $seed = $user->id . $weekNumber . $year;
        
        // Get all properties that haven't been posted this week (query already filters this)
        $availableProperties = $query->get();
        
        if ($availableProperties->isEmpty()) {
            return new LengthAwarePaginator([], 0, 10);
        }
        
        // Separate by post count (overall, not this week)
        $propertiesWithZeroPosts = $availableProperties->filter(fn($p) => ($p->user_post_count ?? 0) == 0);
        $propertiesWithPosts = $availableProperties->filter(fn($p) => ($p->user_post_count ?? 0) > 0);
        
        // Shuffle with consistent seed
        $zeroPostsArray = $propertiesWithZeroPosts->values()->all();
        $withPostsArray = $propertiesWithPosts->values()->all();
        
        mt_srand(crc32($seed));
        shuffle($zeroPostsArray);
        mt_srand(crc32($seed . '_posts'));
        shuffle($withPostsArray);
        
        // Combine
        $orderedProperties = array_merge($zeroPostsArray, $withPostsArray);
        
        // Target is always 100 properties displayed
        $targetCount = 100;
        $finalProperties = [];
        
        if (count($orderedProperties) < $targetCount) {
            // Duplicate properties to reach the target of 100
            $index = 0;
            for ($i = 0; $i < $targetCount; $i++) {
                $finalProperties[] = clone $orderedProperties[$index % count($orderedProperties)];
                $index++;
            }
        } else {
            // Take first 100 items
            $finalProperties = array_slice($orderedProperties, 0, $targetCount);
        }
        
        // Get pagination parameters
        $perPage = $this->getTableRecordsPerPage();
        $page = request()->query('page', 1);
        
        // Slice for current page
        $offset = ($page - 1) * $perPage;
        $itemsForPage = array_slice($finalProperties, $offset, $perPage);
        
        return new LengthAwarePaginator(
            $itemsForPage,
            count($finalProperties),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    protected function applyUserSorting(Builder $query, User $manager): Builder
    {
        if ($manager->sorting_logic === 'random') {
            // For random sorting, we just return the query as-is
            // The actual ordering and duplication is handled in paginateWithDuplicates()
            return $query;
        }
        
        // Default sorting (by price) - already applied in the resource
        // But ensure 0 posts are prioritized. reorder() clears both the
        // orders list AND the bound parameters from the resource's
        // priority orderByRaw — nulling `orders` alone leaves those
        // bindings behind and PDO fails with HY093.
        return $query->reorder()
                     ->orderByRaw('CASE WHEN user_post_count = 0 THEN 0 ELSE 1 END')
                     ->orderBy('harga_global', 'asc');
    }
}
