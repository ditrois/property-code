<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Rumah123Area extends Model
{
    use HasFactory;

    protected $table = 'rumah123_areas';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'id',
        'province_name',
        'city_name',
        'area_name',
    ];

    public function getDisplayLabelAttribute(): string
    {
        return "{$this->area_name} — {$this->city_name}, {$this->province_name}";
    }
}
