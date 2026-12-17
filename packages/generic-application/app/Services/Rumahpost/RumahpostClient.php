<?php

namespace App\Services\Rumahpost;

use App\Models\RumahpostConnection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The HTTP surface of the RumahPost integration. Nothing here knows what a
 * property is — it takes already-built payloads and returns decoded responses,
 * so the payload builder and the job can be tested without HTTP and this can
 * be tested without either.
 */
class RumahpostClient
{
    /**
     * Trades a one-time authorization code for a long-lived bearer token.
     *
     * `redirect_uri` must match the one used at authorize byte-for-byte;
     * RumahPost compares them.
     *
     * @return array{access_token: string, agent: array<string, mixed>, plan: ?array<string, mixed>}
     */
    public function exchangeCode(string $code): array
    {
        $response = Http::asJson()
            ->timeout((int) config('rumahpost.token_timeout', 15))
            ->post(RumahpostConfig::tokenUrl(), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => RumahpostConfig::clientId(),
                'client_secret' => RumahpostConfig::clientSecret(),
                'redirect_uri' => RumahpostConfig::redirectUri(),
            ]);

        if ($response->failed() || ! $response->json('access_token')) {
            throw new RumahpostRequestFailed(
                'Token exchange failed: '.$response->status().' '.mb_substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'agent' => (array) ($response->json('agent') ?? []),
            'plan' => $response->json('plan'),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    public function sync(
        RumahpostConnection $connection,
        string $mode,
        array $properties,
        string $idempotencyKey,
    ): array {
        $response = Http::withToken($connection->access_token)
            ->asJson()
            // The same key across retries makes RumahPost replay its first
            // answer instead of applying the sync twice.
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->timeout((int) config('rumahpost.sync_timeout', 120))
            ->post(RumahpostConfig::syncUrl(), [
                'mode' => $mode,
                // Re-index: json_encode turns a list with gaps into an object,
                // and RumahPost's schema expects an array.
                'properties' => array_values($properties),
            ]);

        $this->throwOnFailure($response, 'Sync');

        return (array) $response->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function disconnect(RumahpostConnection $connection): array
    {
        $response = Http::withToken($connection->access_token)
            ->asJson()
            ->timeout((int) config('rumahpost.token_timeout', 15))
            ->post(RumahpostConfig::disconnectUrl());

        $this->throwOnFailure($response, 'Disconnect');

        return (array) $response->json();
    }

    private function throwOnFailure(Response $response, string $what): void
    {
        if ($response->status() === 401) {
            throw new RumahpostUnauthorized($what.' rejected: koneksi RumahPost sudah dicabut.');
        }

        if ($response->failed()) {
            $retryAfter = $response->header('Retry-After');

            throw new RumahpostRequestFailed(
                $what.' failed: '.$response->status().' '.mb_substr($response->body(), 0, 300),
                $response->status(),
                is_numeric($retryAfter) ? (int) $retryAfter : null,
            );
        }
    }
}
