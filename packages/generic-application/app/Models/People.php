<?php

namespace App\Models;

use App\Traits\HasActivityLogs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class People extends Model
{
    use HasActivityLogs, HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'whatsapp_number', 'category', 'note',
        'property_interest', 'location_interest', 'min_budget', 'max_budget',
        'property_categories_interest', 'locations_interest', 'location_interest_details',
        'min_luas_tanah', 'max_luas_tanah', 'buyer_status',
    ];

    protected $casts = [
        'property_categories_interest' => 'array',
        'locations_interest' => 'array',
        'property_search_analyzed_at' => 'datetime',
    ];

    public const BUYER_STATUS_SEARCHING = 'Masih mencari property';

    public const BUYER_STATUS_NOT_SEARCHING = 'Sudah tidak mencari property';

    public static function buyerStatusOptions(): array
    {
        return [
            self::BUYER_STATUS_SEARCHING => self::BUYER_STATUS_SEARCHING,
            self::BUYER_STATUS_NOT_SEARCHING => self::BUYER_STATUS_NOT_SEARCHING,
        ];
    }

    public function scopeSearchingForProperty(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query
                ->whereNull('buyer_status')
                ->orWhere('buyer_status', '!=', self::BUYER_STATUS_NOT_SEARCHING);
        });
    }

    public function isSearchingForProperty(): bool
    {
        return $this->buyer_status !== self::BUYER_STATUS_NOT_SEARCHING;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (auth()->check()) {
                $model->created_by = auth()->id();
            }
        });
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'buyer_id');
    }

    public function properties()
    {
        return $this->belongsToMany(Property::class, 'property_people');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function propertyMatches()
    {
        return $this->hasMany(BuyerPropertyMatch::class, 'people_id');
    }
}
