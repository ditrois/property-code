<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FbMarketplaceProperty extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['post_started_at' => 'datetime'];
    }
}
