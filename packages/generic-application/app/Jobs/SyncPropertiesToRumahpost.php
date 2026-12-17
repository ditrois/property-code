<?php

namespace App\Jobs;

use App\Models\RumahpostConnection;
use App\Services\Rumahpost\RumahpostClient;
use App\Services\Rumahpost\RumahpostConfig;
use App\Services\Rumahpost\RumahpostRequestFailed;
use App\Services\Rumahpost\RumahpostSyncSet;
use App\Services\Rumahpost\RumahpostUnauthorized;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pushes a snapshot of the eligible set to one RumahPost connection.
 *
 * `full` is the complete Published set and archives anything absent; `partial`
 * is just the properties named. Both go through the same endpoint, so there is
 * one code path on both sides.
 */
class SyncPropertiesToRumahpost implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /**
     * Above `rumahpost.sync_timeout` on purpose, so a slow sync ends by the HTTP
     * client giving up — with an exception this job can record and retry — not
     * by the worker killing the job mid-request. The queue's `retry_after`
     * (660s) is above this in turn, so a long run is never made visible to a
     * second worker while it is still going.
     */
    public int $timeout = 360;

    /**
     * Minted here rather than in handle(): a retry re-runs the same serialized
     * job, so the key survives and RumahPost replays its first answer instead
     * of applying the sync twice.
     */
    public string $idempotencyKey;

    /**
     * @param  array<int, int>|null  $propertyIds  required for partial, ignored for full
     */
    public function __construct(
        public int $connectionId,
        public string $mode = 'full',
        public ?array $propertyIds = null,
    ) {
        $this->idempotencyKey = (string) Str::uuid();
    }

    /**
     * Escalating waits: a RumahPost outage is measured in minutes, and there is
     * nothing useful to do in the meantime — the daily full sync repairs any
     * drift if every attempt fails.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(RumahpostClient $client, RumahpostSyncSet $set): void
    {
        if (! RumahpostConfig::enabled()) {
            return;
        }

        $connection = RumahpostConnection::query()->find($this->connectionId);

        if ($connection === null) {
            // Disconnected between dispatch and run. Nothing to do, and
            // nothing wrong.
            return;
        }

        $payload = $this->mode === 'partial'
            ? $set->partial($this->propertyIds ?? [])
            : $set->full();

        if ($payload['properties'] === [] && $this->mode === 'partial') {
            // Every named property was rejected locally. Sending an empty
            // partial would be a no-op on RumahPost's side, but the reasons
            // still belong on the connection so the user can act on them.
            $connection->recordSuccess($this->mode, [], 0, $payload['rejected']);

            return;
        }

        if ($payload['properties'] === [] && $payload['eligible'] > 0) {
            // A full sync archives whatever is absent from it, so an empty
            // payload built from a non-empty eligible set would take every live
            // listing down. That is the signature of a misconfiguration — an
            // unmapped category, a broken photo disk — not of a genuinely empty
            // catalogue, which arrives here with eligible == 0 and is sent.
            $message = sprintf(
                'Full sync aborted: all %d eligible properties were rejected locally, and sending an empty full sync would archive every live listing.',
                $payload['eligible'],
            );

            Log::error('rumahpost.sync.all_rejected', [
                'connection_id' => $connection->id,
                'eligible' => $payload['eligible'],
                'rejected' => $payload['rejected'],
            ]);

            $connection->update(['last_rejected' => $payload['rejected']]);
            $connection->recordError($message);

            return;
        }

        if ($payload['truncated'] > 0) {
            Log::warning('rumahpost.sync.truncated', [
                'connection_id' => $connection->id,
                'dropped' => $payload['truncated'],
                'limit' => RumahpostConfig::fullSyncLimit(),
            ]);
        }

        try {
            $response = $client->sync(
                $connection,
                $this->mode,
                $payload['properties'],
                $this->idempotencyKey,
            );
        } catch (RumahpostUnauthorized $e) {
            // Terminal: there is no refresh token, so a revoked connection will
            // never start working again. Drop it and stop retrying, which is
            // also how the user finds out they need to reconnect.
            Log::warning('rumahpost.sync.unauthorized', ['connection_id' => $connection->id]);
            $connection->delete();
            $this->fail($e);

            return;
        } catch (RumahpostRequestFailed $e) {
            $connection->recordError($e->getMessage());

            if ($e->retryAfter !== null) {
                $this->release($e->retryAfter);

                return;
            }

            throw $e;
        }

        $connection->recordSuccess(
            $this->mode,
            $response,
            $payload['truncated'],
            $payload['rejected'],
        );
    }

    public function failed(\Throwable $e): void
    {
        RumahpostConnection::query()->find($this->connectionId)?->recordError($e->getMessage());
    }
}
