<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadyVideoDelivery extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['property_ids' => 'array', 'due_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime', 'last_checked_at' => 'immutable_datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ReadyVideoCampaign::class, 'ready_video_campaign_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BufferAccount::class, 'buffer_account_id');
    }
}
