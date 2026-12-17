<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyStatusConfirmation extends Model
{
    protected $fillable = ['confirmed_by', 'photos', 'confirmed_at', 'confirmed_status'];

    protected function casts(): array
    {
        return ['photos' => 'array', 'confirmed_at' => 'datetime'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->role === 'Admin') {
            return $query;
        }

        if (! in_array($user->role, ['Property Lister', 'Promotor'], true)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn (Builder $allowed) => $allowed
            ->where('confirmed_by', $user->id)
            ->orWhereHas('property', fn (Builder $properties) => $properties->where('property_lister_id', $user->id)));
    }
}
