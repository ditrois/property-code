<?php

namespace App\Models;

use App\Traits\HasActivityLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class PropertyCategory extends Model
{
    use HasActivityLogs, HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'parent_id', 'image', 'full_path'];

    protected static function booted(): void
    {
        static::saving(function (PropertyCategory $category): void {
            $category->full_path = $category->computeFullPath();
        });

        static::saved(function (PropertyCategory $category): void {
            Cache::forget('home:v2');
            Cache::forget('properties:sidebar:v2');
            if ($category->wasChanged(['name', 'parent_id'])) {
                $category->refreshDescendantsFullPath();
            }
        });

        static::deleted(function (): void {
            Cache::forget('home:v2');
            Cache::forget('properties:sidebar:v2');
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(PropertyCategory::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(PropertyCategory::class, 'parent_id');
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'category_id');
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
     * Get all child category IDs including nested children (single query).
     */
    public function getAllChildrenIds(): array
    {
        return static::descendantIdsOf($this->id);
    }

    /**
     * Compute descendant IDs of any categories in $rootIds using a single query.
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
}
