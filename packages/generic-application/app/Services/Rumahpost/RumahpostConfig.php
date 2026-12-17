<?php

namespace App\Services\Rumahpost;

/**
 * One place to ask whether the integration is switched on, and where its
 * endpoints live.
 *
 * Until RumahPost issues credentials, `enabled()` is false: the connect button
 * is disabled, the OAuth routes bounce back with an explanation, and every
 * sync job returns without making a request. That is what lets this ship
 * before the credentials exist — and it is also why the whole feature is inert
 * in tests unless a test sets the config itself.
 */
class RumahpostConfig
{
    public static function enabled(): bool
    {
        return self::clientId() !== null && self::clientSecret() !== null;
    }

    public static function clientId(): ?string
    {
        return self::nonEmpty(config('rumahpost.client_id'));
    }

    public static function clientSecret(): ?string
    {
        return self::nonEmpty(config('rumahpost.client_secret'));
    }

    /**
     * RumahPost compares this byte-for-byte between the authorize redirect and
     * the token exchange, so both callers read it here.
     */
    public static function redirectUri(): string
    {
        return self::nonEmpty(config('rumahpost.redirect_uri'))
            ?? route('oauth.rumahpost.callback');
    }

    public static function authorizeUrl(): string
    {
        return self::baseUrl().'/integrasi/property/authorize';
    }

    public static function tokenUrl(): string
    {
        return self::baseUrl().'/api/integrations/property/token';
    }

    public static function syncUrl(): string
    {
        return self::baseUrl().'/api/integrations/property/sync';
    }

    public static function disconnectUrl(): string
    {
        return self::baseUrl().'/api/integrations/property/disconnect';
    }

    public static function fullSyncLimit(): int
    {
        return max(1, (int) config('rumahpost.full_sync_limit', 500));
    }

    /** @return array<string, string> */
    public static function propertyTypes(): array
    {
        return (array) config('rumahpost.property_types', []);
    }

    public static function baseUrl(): string
    {
        return rtrim((string) config('rumahpost.base_url'), '/');
    }

    private static function nonEmpty(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return ($value === null || $value === '') ? null : $value;
    }
}
