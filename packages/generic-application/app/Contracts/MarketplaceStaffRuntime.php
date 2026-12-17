<?php

namespace App\Contracts;

use App\Models\Property;

interface MarketplaceStaffRuntime
{
    public function profiles(): array;

    public function imported(): bool;

    public function progress(Property $property): array;

    /** @return list<array{kind:string,version:?string,text:string}> */
    public function postingGuidance(): array;

    public function requestPropertyIssue(int $propertyId): void;

    public function updateWork(bool $includeBaselines): array;

    public function sourceClockGuidance(): string;

    public function updateIssueGuidance(): string;

    public function historicalBaselineKey(): string;

    public function historicalBaselineConfirmation(): string;

    public function previewHistoricalBaselines(): array;

    public function acceptHistoricalBaselines(string $fingerprint): array;

    public function historicalBaselineReceipt(): ?array;
}
