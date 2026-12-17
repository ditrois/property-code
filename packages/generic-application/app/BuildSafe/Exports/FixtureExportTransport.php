<?php

declare(strict_types=1);

namespace App\BuildSafe\Exports;

use LogicException;

final class FixtureExportTransport
{
    public function __construct(string $token)
    {
        if (! app()->environment('testing') || $token === '' || ! hash_equals((string) config('fixture-export.fake-key'), $token)) {
            throw new LogicException('Fixture transport does not accept real credentials.');
        }
    }

    public function issues(string $repository, string $state, bool $fresh): array
    {
        self::restrict($repository);
        if ($state !== 'all' || ! $fresh) {
            throw new LogicException('Expected a fresh lookup across all fixture issue states.');
        }
        $gateway = app(FixtureExportGateway::class);

        return $gateway->hideIssues ? [] : array_values($gateway->items);
    }

    public function comments(string $repository, int $number): array
    {
        self::restrict($repository);

        return app(FixtureExportGateway::class)->comments[$number] ?? [];
    }

    public function comment(string $repository, int $number, string $body): string
    {
        self::restrict($repository);

        return app(FixtureExportGateway::class)->addComment($number, $body);
    }

    private static function restrict(string $repository): void
    {
        if ($repository !== FixtureExportGateway::REPOSITORY) {
            throw new LogicException('The repository is outside the export fixture.');
        }
    }
}
