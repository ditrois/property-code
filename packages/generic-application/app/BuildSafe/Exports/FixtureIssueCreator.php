<?php

declare(strict_types=1);

namespace App\BuildSafe\Exports;

final class FixtureIssueCreator
{
    public function __construct(private readonly FixtureExportGateway $gateway) {}

    public function create(string $title, string $body, array $labels): string
    {
        return $this->gateway->create($title, $body, $labels);
    }
}
