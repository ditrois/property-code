<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuctionSyncLog extends Model
{
    protected $fillable = [
        'started_at',
        'ended_at',
        'pages_fetched',
        'items_created',
        'items_updated',
        'items_ended',
        'items_skipped_detached',
        'errors',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'errors' => 'array',
    ];
}
