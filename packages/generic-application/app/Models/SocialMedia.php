<?php

namespace App\Models;

use App\Traits\HasActivityLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SocialMedia extends Model
{
    use HasFactory, SoftDeletes, HasActivityLogs;

    protected $fillable = [
        'name',
        'url',
        'icon',
        'note',
        'wajib',
    ];

    protected $casts = [
        'wajib' => 'boolean',
    ];

    // Mirrors the DB migration default. Without this, a freshly created model
    // (before save) reports `wajib` as null until reloaded from the DB.
    protected $attributes = [
        'wajib' => true,
    ];
}
