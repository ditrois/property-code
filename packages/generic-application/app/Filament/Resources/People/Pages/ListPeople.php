<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PeopleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPeople extends ListRecords
{
    protected static string $resource = PeopleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'buyer' => Tab::make('Buyer')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('category', 'Buyer')),
            'broker' => Tab::make('Broker')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('category', 'Broker')),
            'developer' => Tab::make('Developer')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('category', 'Developer')),
            'bank' => Tab::make('Bank')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('category', 'Bank')),
            'owner' => Tab::make('Owner')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('category', 'Owner')),
            'notaris' => Tab::make('Notaris')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('category', 'Notaris')),
        ];
    }
}
