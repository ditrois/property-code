<?php

namespace App\Services\Rumahpost;

use App\Models\RumahpostConnection;
use Illuminate\Support\Facades\Log;

class RumahpostConnectionManager
{
    public function __construct(private readonly RumahpostClient $client = new RumahpostClient) {}

    /**
     * Revokes at RumahPost, then drops the local row.
     *
     * The row goes either way. Once the user has asked to disconnect, the local
     * token is useless to them, and keeping the row on a failed remote call
     * would strand them with a connection they cannot remove. RumahPost also
     * offers disconnect from its own settings, and treats a revoked token as
     * disconnected on the next call regardless.
     *
     * RumahPost archives the synced listings rather than deleting them, so the
     * posting history the agent's stats are built from survives.
     */
    public function disconnect(RumahpostConnection $connection): void
    {
        try {
            $this->client->disconnect($connection);
        } catch (\Throwable $e) {
            Log::warning('rumahpost.disconnect.remote_failed', [
                'connection_id' => $connection->id,
                'error' => $e->getMessage(),
            ]);
        }

        $connection->delete();
    }
}
