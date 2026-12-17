<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One property user's connection to their RumahPost account.
 *
 * `user_id` is unique: connecting again replaces the previous connection, and
 * the old token dies with it.
 */
class RumahpostConnection extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'rumahpost_agent_id',
        'agent_name',
        'agent_email',
        'access_token',
        'plan_code',
        'max_active_listings',
        'last_synced_at',
        'last_sync_mode',
        'last_synced_count',
        'last_selected_count',
        'last_archived_count',
        'last_rejected',
        'last_truncated_count',
        'last_error',
        'last_error_at',
        'connected_at',
    ];

    protected $hidden = [
        'access_token',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'last_rejected' => 'array',
        'last_synced_at' => 'datetime',
        'last_error_at' => 'datetime',
        'connected_at' => 'datetime',
        'max_active_listings' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * How many listings this connection's plan keeps live. A missing plan is
     * zero, not unlimited — RumahPost archives everything without one.
     */
    public function quota(): int
    {
        return max(0, (int) $this->max_active_listings);
    }

    public function recordSuccess(string $mode, array $response, int $truncated, array $localRejections): void
    {
        $this->update([
            'last_synced_at' => now(),
            'last_sync_mode' => $mode,
            'last_synced_count' => (int) ($response['synced'] ?? 0),
            'last_selected_count' => (int) ($response['selected'] ?? 0),
            'last_archived_count' => (int) ($response['archived'] ?? 0),
            // Both lists matter to the user and both describe "this listing
            // did not go up, here is why", so they are shown as one.
            'last_rejected' => array_values(array_merge(
                $localRejections,
                (array) ($response['rejected'] ?? []),
            )),
            'last_truncated_count' => $truncated,
            'plan_code' => $response['plan']['code'] ?? $this->plan_code,
            'max_active_listings' => $response['plan']['maxActiveListings'] ?? $this->max_active_listings,
            'last_error' => null,
            'last_error_at' => null,
        ]);
    }

    public function recordError(string $message): void
    {
        $this->update([
            'last_error' => mb_substr($message, 0, 1000),
            'last_error_at' => now(),
        ]);
    }
}
