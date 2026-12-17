<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class RecurringIssueRun extends Model
{
    protected $guarded = [];

    /** The app runs in WITA; scheduler ledger timestamps are always UTC. */
    protected function asDateTime($value)
    {
        return is_string($value) ? Carbon::parse($value, 'UTC') : parent::asDateTime($value);
    }

    public function freshTimestamp()
    {
        return Carbon::now('UTC');
    }

    public function fromDateTime($value)
    {
        return empty($value) ? $value : $this->asDateTime($value)->utc()->format($this->getDateFormat());
    }

    protected function casts(): array
    {
        return [
            'occurrence_at' => 'immutable_datetime',
            'post_attempted_at' => 'immutable_datetime',
            'next_retry_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }
}
