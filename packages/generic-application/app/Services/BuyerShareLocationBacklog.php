<?php

namespace App\Services;

use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;

class BuyerShareLocationBacklog
{
    public function query(?int $propertyListerId = null): Builder
    {
        return Property::query()
            ->where('status', 'Published')
            ->where(function (Builder $query) {
                $query->whereNull('link_gmaps_share')
                    ->orWhere('link_gmaps_share', '');
            })
            ->when(
                $propertyListerId !== null,
                fn (Builder $query) => $query->where('property_lister_id', $propertyListerId),
            );
    }
}
