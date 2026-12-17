<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BufferPostSlot extends Model
{
    use HasFactory;

    protected $fillable = [
        'buffer_account_id',
        'scheduled_at',
        'claimed_at',
        'buffer_post_id',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'claimed_at' => 'datetime',
    ];

    public function bufferAccount(): BelongsTo
    {
        return $this->belongsTo(BufferAccount::class);
    }

    public function bufferPost(): BelongsTo
    {
        return $this->belongsTo(BufferPost::class);
    }

    public function scopeDue(Builder $query, ?\DateTimeInterface $since = null, ?\DateTimeInterface $until = null): Builder
    {
        $until ??= now();
        $since ??= now()->subMinutes(5);
        return $query
            ->whereNull('claimed_at')
            ->whereBetween('scheduled_at', [$since, $until]);
    }
}
