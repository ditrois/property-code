<?php

namespace App\BuildSafe;

use App\Contracts\MarketplaceStaffRuntime;
use App\Models\Property;

/** UI-only synthetic data. Not a replacement for the private workflow engine. */
final class FixtureMarketplaceStaff implements MarketplaceStaffRuntime
{
    public array $requestedProperties = [];

    private ?array $baselineReceipt = null;

    private function assertIsolated(): void
    {
        $db = app('db')->connection();
        if (! app()->environment('testing') || $db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:') {
            throw new \LogicException('Only the synthetic Marketplace UI runtime is installed');
        }
    }

    public function profiles(): array
    {
        $this->assertIsolated();

        return ['fixture-profile' => ['name' => 'Synthetic profile', 'facebookName' => 'Synthetic profile', 'chrome' => 'Synthetic browser']];
    }

    public function imported(): bool
    {
        $this->assertIsolated();

        return true;
    }

    public function progress(Property $property): array
    {
        $this->assertIsolated();
        if (! str_starts_with($property->title, 'Synthetic ')) {
            throw new \LogicException('Only an invented property may reach the UI fixture');
        }

        return [['name' => 'Synthetic profile', 'chrome' => 'Synthetic browser', 'approved' => 0, 'pending' => 0,
            'recorded' => 0, 'reservations' => 0, 'capacity_used' => 0, 'owner_deleted_released' => 0,
            'remaining_slots' => 3, 'upload_slots' => 0, 'daily_used' => 0, 'next' => 'Synthetic review only',
            'linked_group_references' => 0, 'reconciled_legacy_reservations' => 0,
            'historical_capacity_limit' => 3, 'linked_legacy_aliases' => 0]];
    }

    public function postingGuidance(): array
    {
        $this->assertIsolated();

        return [['kind' => 'photo', 'version' => 'synthetic-photo-v1', 'text' => 'Synthetic photo guidance; no live publishing.']];
    }

    public function requestPropertyIssue(int $propertyId): void
    {
        $this->assertIsolated();
        if (! str_starts_with(Property::findOrFail($propertyId)->title, 'Synthetic ')) {
            throw new \LogicException('Only an invented issue request may be recorded');
        }
        $this->requestedProperties[] = $propertyId;
    }

    public function updateWork(bool $includeBaselines): array
    {
        $this->assertIsolated();

        return ['rows' => [], 'title_price_update_count' => 0, 'availability_update_count' => 0,
            'baseline_count' => 0, 'other_review_count' => 0,
            'issue_gate' => ['version' => 'synthetic-update-gate', 'allow_update_issue' => false, 'pending_update_count' => 0]];
    }

    public function sourceClockGuidance(): string
    {
        return 'Synthetic source-clock guidance';
    }

    public function updateIssueGuidance(): string
    {
        return 'Synthetic issue request guidance; no real issue or external writer.';
    }

    public function historicalBaselineKey(): string
    {
        return 'synthetic-historical-baseline';
    }

    public function historicalBaselineConfirmation(): string
    {
        return 'Confirm an empty synthetic baseline only; this does not change a live listing.';
    }

    public function previewHistoricalBaselines(): array
    {
        $this->assertIsolated();

        return ['fingerprint' => 'synthetic-baseline-plan', 'count' => 0, 'candidates' => []];
    }

    public function acceptHistoricalBaselines(string $fingerprint): array
    {
        $this->assertIsolated();
        if ($fingerprint !== 'synthetic-baseline-plan' || $this->baselineReceipt !== null) {
            throw new \LogicException('The synthetic baseline may only be accepted once with its exact preview');
        }

        return $this->baselineReceipt = ['count' => 0, 'fingerprint' => $fingerprint, 'listing_ids' => []];
    }

    public function historicalBaselineReceipt(): ?array
    {
        $this->assertIsolated();

        return $this->baselineReceipt;
    }
}
