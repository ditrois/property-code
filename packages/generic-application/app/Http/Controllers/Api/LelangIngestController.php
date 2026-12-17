<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\AuctionSyncLog;
use App\Services\AuctionSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Endpoints for the "local-in-Indonesia fetcher" workflow.
 *
 * Architecture: the Laravel Cloud app's egress IP is blocked by
 * auction.fixture.invalid. A small fetcher (the `lelang:fetch-and-push` artisan
 * command) runs from an Indonesian IP, paginates the upstream API, and
 * POSTs the raw items here in batches. Auth is a shared bearer token.
 */
class LelangIngestController extends Controller
{
    public function __construct(protected AuctionSyncService $sync) {}

    /**
     * POST /api/v1/lelang/session
     *
     * Open a sync session. Returns a session_id used to correlate batches
     * to a single AuctionSyncLog row.
     */
    public function startSession(Request $request): JsonResponse
    {
        $log = AuctionSyncLog::create(['started_at' => now()]);

        return response()->json([
            'session_id' => (string) $log->id,
            'started_at' => $log->started_at?->toIso8601String(),
        ]);
    }

    /**
     * POST /api/v1/lelang/ingest
     *
     * Body:
     *   { "session_id": "12", "items": [ {raw auction.fixture.invalid item}, ... ] }
     */
    public function ingest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'string'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*' => ['array'],
        ]);

        $sessionId = $data['session_id'];
        $log = AuctionSyncLog::find($sessionId);

        if (! $log || $log->ended_at !== null) {
            return response()->json([
                'error' => 'Invalid or already-closed session_id.',
            ], 422);
        }

        $result = $this->sync->upsertBatch($data['items']);

        $log->increment('items_created', $result['created']);
        $log->increment('items_updated', $result['updated']);
        $log->increment('items_skipped_detached', $result['skipped_detached']);
        $log->increment('pages_fetched', 1);

        if (! empty($result['errors'])) {
            $existing = is_array($log->errors) ? $log->errors : [];
            $log->update(['errors' => array_merge($existing, $result['errors'])]);
        }

        return response()->json([
            'session_id' => $sessionId,
            'created' => $result['created'],
            'updated' => $result['updated'],
            'skipped_detached' => $result['skipped_detached'],
            'failed' => $result['failed'],
            'errors' => $result['errors'],
            // Echo back the seen ids so the fetcher can accumulate them
            // and pass the full list to /finalize without us needing a
            // cross-request cache on the server.
            'seen_external_ids' => $result['seen_external_ids'],
        ]);
    }

    /**
     * POST /api/v1/lelang/finalize
     *
     * Body: { "session_id": "12" }
     *
     * Marks the session done, runs the "mark unseen past-date auctions as
     * ended" sweep, returns the final counters.
     */
    public function finalize(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'string'],
            'seen_external_ids' => ['present', 'array'],
            'seen_external_ids.*' => ['string'],
        ]);

        $sessionId = $data['session_id'];
        $log = AuctionSyncLog::find($sessionId);

        if (! $log) {
            return response()->json(['error' => 'Unknown session_id.'], 422);
        }

        if ($log->ended_at !== null) {
            return response()->json([
                'session_id' => $sessionId,
                'already_finalized' => true,
                'items_created' => $log->items_created,
                'items_updated' => $log->items_updated,
                'items_ended' => $log->items_ended,
                // A retried 422 must not turn a skipped reconciliation into
                // success merely because the failed session was closed.
                'reconciliation_skipped' => collect($log->errors ?? [])->contains(fn ($error) => ($error['stage'] ?? null) === 'finalize'),
                'reconciliation_completed' => empty($log->errors),
                'errors' => $log->errors ?? [],
            ]);
        }

        // An empty seen-list means the fetcher finished having seen nothing.
        // Upstream genuinely listing zero lots for a whole province is far less
        // likely than a glitch or a silently-truncated crawl, and reconciling on
        // it would end every active synced lot. Refuse instead.
        if ($data['seen_external_ids'] === []) {
            $existing = is_array($log->errors) ? $log->errors : [];
            $log->update([
                'ended_at' => now(),
                'items_ended' => 0,
                'errors' => array_merge($existing, [[
                    'stage' => 'finalize',
                    'error' => 'Reconciliation skipped: the session saw no lots, which would have ended every active synced lot.',
                ]]),
            ]);

            Log::warning('LelangIngest finalize saw no lots; reconciliation skipped', [
                'session_id' => $sessionId,
            ]);

            return response()->json([
                'session_id' => $sessionId,
                'items_created' => $log->items_created,
                'items_updated' => $log->items_updated,
                'items_ended' => 0,
                'reconciliation_skipped' => true,
                'errors' => $log->errors ?? [],
            ]);
        }

        // A province-wide crawl should never reconcile from a tiny partial payload.
        // Refuse to end records when the seen set is less than half of the
        // current upstream-owned active inventory that reconciliation can
        // actually end. Archived/ended historical rows accumulate forever
        // and must not make every future complete catalogue look partial.
        // Manual/detached lots remain outside this sweep and its denominator.
        $knownSynced = Auction::query()->fromUpstream()
            ->whereNotNull('external_id')->where('status', Auction::STATUS_ACTIVE)->count();
        $seenCount = count(array_unique($data['seen_external_ids']));
        $minimumSafeSeen = max(1, (int) ceil($knownSynced * 0.5));

        if ($seenCount < $minimumSafeSeen) {
            $existing = is_array($log->errors) ? $log->errors : [];
            $log->update([
                'ended_at' => now(),
                'items_ended' => 0,
                'errors' => array_merge($existing, [[
                    'stage' => 'finalize',
                    'error' => "Reconciliation skipped: seen set {$seenCount} is below safety floor {$minimumSafeSeen} for {$knownSynced} synced lots.",
                ]]),
            ]);

            Log::warning('LelangIngest finalize rejected a partial seen set', [
                'session_id' => $sessionId,
                'seen_count' => $seenCount,
                'known_synced' => $knownSynced,
                'minimum_safe_seen' => $minimumSafeSeen,
            ]);

            return response()->json([
                'error' => 'Reconciliation refused because the seen set is implausibly small.',
                'session_id' => $sessionId,
                'seen_count' => $seenCount,
                'known_synced' => $knownSynced,
                'minimum_safe_seen' => $minimumSafeSeen,
                'items_ended' => 0,
            ], 422);
        }

        $ended = $this->sync->markEndedExcept($data['seen_external_ids']);

        $log->update([
            'ended_at' => now(),
            'items_ended' => $ended,
        ]);

        Log::info('LelangIngest session finalized', [
            'session_id' => $sessionId,
            'created' => $log->items_created,
            'updated' => $log->items_updated,
            'ended' => $ended,
        ]);

        return response()->json([
            'session_id' => $sessionId,
            'items_created' => $log->items_created,
            'items_updated' => $log->items_updated,
            'items_ended' => $ended,
            'reconciliation_completed' => true,
            'errors' => $log->errors ?? [],
        ]);
    }
}
