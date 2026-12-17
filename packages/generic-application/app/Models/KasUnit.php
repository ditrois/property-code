<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class KasUnit extends Model
{
    use HasFactory;

    public const PROPERTY_SLUG = 'property';

    protected $fillable = [
        'name',
        'slug',
    ];

    protected static function booted(): void
    {
        static::creating(function (KasUnit $kasUnit): void {
            $kasUnit->slug ??= Str::slug($kasUnit->name);
        });
    }

    public function kasEntries(): HasMany
    {
        return $this->hasMany(Kas::class);
    }

    public static function propertyId(): ?int
    {
        return static::query()
            ->where('slug', self::PROPERTY_SLUG)
            ->value('id');
    }
}
