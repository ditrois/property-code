<?php

namespace App\Http\Controllers;

use App\BuildSafe\FixtureLedgerState as RecurringIssueState;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MarketplaceLedgerExportController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()?->role === 'Admin', 403);
        $validated = $request->validate([
            'ledger' => ['required', Rule::in(['marketplace-properties', 'marketplace-lelang'])],
        ]);
        $state = RecurringIssueState::where('key', $validated['ledger'])->firstOrFail();
        $payload = $state->payload;
        $snapshot = [
            'schema' => 'marketplace-ledger-readonly-v1',
            'read_only' => true,
            'ledger_key' => $state->key,
            'generated_at' => now()->toIso8601String(),
            'state_updated_at' => $state->updated_at?->toIso8601String(),
            // Same encoding as the monitor's optimistic-lock version. No status
            // or approval is inferred from the hash or an empty/missing field.
            'ledger_sha256' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
            'payload' => $payload,
        ];

        return response()->streamDownload(
            fn () => print (json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            $state->key.'-readonly.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store'],
        );
    }
}
