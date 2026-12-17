<?php

declare(strict_types=1);

namespace App\BuildSafe;

use LogicException;

/** Observe expected job reports without emitting GitHub issues or log data. */
final class FixturePostingFailureReporter
{
    public const KIND_VIDEO = 'video';

    public const KIND_POST = 'post';

    public array $recorded = [];

    public function report(string $kind, string $message, array $data): void
    {
        if (! app()->environment('testing') || ! str_starts_with((string) ($data['Akun'] ?? ''), 'Synthetic Buffer ')) {
            throw new LogicException('Only synthetic failures may reach this observer.');
        }
        $this->recorded[] = [$kind, $data['Buffer account'] ?? null];
    }
}
