<?php

declare(strict_types=1);

namespace App\BuildSafe;

use Illuminate\Database\Eloquent\Model;

/** Synthetic inline JSON only. No private ledger writer, chunker or transport. */
final class FixtureLedgerState extends Model
{
    protected $table = 'recurring_issue_states';
    protected $fillable = ['key', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
