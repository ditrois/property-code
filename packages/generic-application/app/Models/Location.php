<?php

namespace App\Models;

use App\Traits\HasActivityLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Location extends Model
{
    use HasActivityLogs, HasFactory, SoftDeletes;

    protected $fillable = ['name', 'parent_id', 'full_path', 'rumah123_area_id', 'rumah123_code'];

    protected static function booted(): void
    {
        static::saving(function (Location $location): void {
            $location->full_path = $location->computeFullPath();
        });

        static::saved(function (Location $location): void {
            Cache::forget('home:v2');
            Cache::forget('properties:sidebar:v2');
            if ($location->wasChanged(['name', 'parent_id'])) {
                $location->refreshDescendantsFullPath();
            }
        });

        static::deleted(function (): void {
            Cache::forget('home:v2');
            Cache::forget('properties:sidebar:v2');
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Location::class, 'parent_id');
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'location_id');
    }

    public function rumah123Area(): BelongsTo
    {
        return $this->belongsTo(Rumah123Area::class, 'rumah123_area_id');
    }

    public function getFullPathAttribute(?string $value): string
    {
        if (! empty($value)) {
            return $value;
        }
        return $this->computeFullPath();
    }

    public function computeFullPath(): string
    {
        $parts = [$this->name];
        $parent = $this->parent_id
            ? static::query()->find($this->parent_id)
            : null;

        $guard = 0;
        while ($parent && $guard++ < 32) {
            array_unshift($parts, $parent->name);
            $parent = $parent->parent_id
                ? static::query()->find($parent->parent_id)
                : null;
        }

        return implode(' → ', $parts);
    }

    protected function refreshDescendantsFullPath(): void
    {
        foreach ($this->children()->get() as $child) {
            $child->save();
        }
    }

    /**
     * Get all child IDs including nested children (single query).
     */
    public function getAllChildrenIds(): array
    {
        return static::descendantIdsOf($this->id);
    }

    /**
     * Get all parent IDs up to the root
     */
    public function getAllParentIds(): array
    {
        $ids = [];
        $parent = $this->parent_id
            ? static::query()->select('id', 'parent_id')->find($this->parent_id)
            : null;

        $guard = 0;
        while ($parent && $guard++ < 32) {
            $ids[] = $parent->id;
            $parent = $parent->parent_id
                ? static::query()->select('id', 'parent_id')->find($parent->parent_id)
                : null;
        }

        return $ids;
    }

    /**
     * Compute descendant IDs of any locations in $rootIds using a single query.
     *
     * @param  int|array<int,int>  $rootIds
     * @return array<int,int>
     */
    public static function descendantIdsOf($rootIds): array
    {
        $rootIds = is_array($rootIds) ? $rootIds : [$rootIds];
        if (empty($rootIds)) {
            return [];
        }

        $all = static::query()->select('id', 'parent_id')->get();
        $childrenByParent = [];
        foreach ($all as $row) {
            $childrenByParent[$row->parent_id ?? 0][] = $row->id;
        }

        $result = [];
        $stack = $rootIds;
        $guard = 0;
        while ($stack && $guard++ < 10000) {
            $id = array_pop($stack);
            foreach ($childrenByParent[$id] ?? [] as $childId) {
                $result[] = $childId;
                $stack[] = $childId;
            }
        }

        return $result;
    }

    /**
     * Search locations by name including children.
     *
     * @return array<int,int>
     */
    public static function searchWithParents(string $search): array
    {
        $matchingIds = static::where('name', 'like', '%' . $search . '%')->pluck('id')->all();
        if (empty($matchingIds)) {
            return [];
        }

        return array_values(array_unique(array_merge(
            $matchingIds,
            static::descendantIdsOf($matchingIds)
        )));
    }
}
