<?php

namespace App\Filament\Resources\TugasUpdateStatuses\Pages;

use App\Filament\Resources\TugasUpdateStatuses\TugasUpdateStatusResource;
use App\Models\Property;
use App\Models\User;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListTugasUpdateStatuses extends ListRecords
{
    protected static string $resource = TugasUpdateStatusResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getTabs(): array
    {
        $user = auth()->user();

        if ($user->role === 'Admin') {
            $listerIds = Property::query()
                ->where('status', 'Published')
                ->whereNotNull('property_lister_id')
                ->distinct()
                ->pluck('property_lister_id');

            $listers = User::whereIn('id', $listerIds)
                ->orderBy('name')
                ->get(['id', 'name']);

            $tabs = [];
            foreach ($listers as $lister) {
                $tabs['user_' . $lister->id] = Tab::make($lister->name)
                    ->modifyQueryUsing(fn (Builder $query) => $query->where('property_lister_id', $lister->id));
            }

            $tabs['semua_tugas'] = Tab::make('Semua Tugas');

            return $tabs;
        }

        return [
            'tugas_saya' => Tab::make('Tugas Saya')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('property_lister_id', auth()->id())),
            'semua_tugas' => Tab::make('Semua Tugas'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        $user = auth()->user();

        if ($user->role === 'Admin') {
            return 'user_' . $user->id;
        }

        return 'tugas_saya';
    }
}
