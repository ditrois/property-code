<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FbMarketplaceListing extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array', 'legacy_payload' => 'array', 'accepted_title_price_baseline' => 'array',
            'approval_verified' => 'boolean', 'baseline_verified' => 'boolean',
            'protected' => 'boolean', 'legacy' => 'boolean', 'version' => 'integer',
            'submitted_at' => 'datetime', 'observed_at' => 'datetime',
            'owner_verified_at' => 'datetime', 'buyer_verified_at' => 'datetime',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
