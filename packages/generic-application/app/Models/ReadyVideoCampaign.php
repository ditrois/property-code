<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ReadyVideoCampaign extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['targets' => 'array', 'weekdays' => 'array', 'property_snapshot' => 'array',
            'starts_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'next_due_at' => 'immutable_datetime'];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(ReadyVideo::class, 'ready_video_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(ReadyVideoDelivery::class);
    }

    public function audit(string $action, array $details = []): void
    {
        DB::table('ready_video_audits')->insert(['ready_video_campaign_id' => $this->id,
            'user_id' => auth()->id(), 'action' => $action, 'details' => json_encode($details), 'created_at' => now()]);
    }

    protected static function booted(): void
    {
        static::creating(function (self $campaign): void {
            $campaign->status = 'draft';
            $campaign->next_due_at = null;
            $campaign->created_by ??= auth()->id();
        });
        static::updating(function (self $campaign): void {
            if ($campaign->isDirty(['ready_video_id', 'caption', 'targets', 'starts_at', 'expires_at', 'recurrence', 'interval_days', 'weekdays', 'month_end', 'max_occurrences'])) {
                if (! in_array($campaign->getRawOriginal('status'), ['draft', 'paused', 'held'], true)) {
                    throw new \DomainException('Hanya draft atau kampanye yang dijeda/ditahan dapat diubah.');
                }
                // Any edit requires re-approval and a fresh property snapshot.
                $campaign->status = 'draft';
                $campaign->next_due_at = null;
                $campaign->property_snapshot = null;
            }
        });
        static::saved(function (self $campaign): void {
            $changes = collect($campaign->getChanges())->except(['updated_at'])->all();
            if ($campaign->wasRecentlyCreated || $changes !== []) {
                $campaign->audit($campaign->wasRecentlyCreated ? 'created_draft' : 'updated', [
                    'before' => array_intersect_key($campaign->getRawOriginal(), $changes), 'changes' => $changes]);
            }
        });
    }
}
