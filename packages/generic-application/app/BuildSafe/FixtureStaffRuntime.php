<?php

namespace App\BuildSafe;

use App\Contracts\BuyerMatchQueue;
use App\Contracts\OwnerProfitPolicy;
use App\Contracts\StaffGuidance;
use App\Contracts\PublicMediaDefaults;
use App\Models\People;

final class FixtureStaffRuntime implements BuyerMatchQueue, OwnerProfitPolicy, StaffGuidance, PublicMediaDefaults
{
    public array $buyers = [];

    public function patokDirectory(): ?string
    {
        $this->assertIsolated();

        return null;
    }

    public function backgroundMusicPath(): ?string
    {
        $this->assertIsolated();

        return null;
    }

    public function contractorImages(): array
    {
        $this->assertIsolated();

        return [];
    }

    public function rumah123Upload(): string
    {
        $this->assertIsolated();

        return 'Synthetic operator guidance; no live portal operation is permitted.';
    }

    private function assertIsolated(): void
    {
        $db = app('db')->connection();
        if (! app()->environment('testing') || $db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:') {
            throw new \LogicException('Only the independent synthetic staff fixture is supported');
        }
    }

    public function queueNewBuyer(int $buyerId): void
    {
        $this->assertIsolated();
        if (! str_starts_with((string) People::findOrFail($buyerId)->name, 'Synthetic ')) {
            throw new \LogicException('Only an invented buyer may be queued in this fixture');
        }
        $this->buyers[] = $buyerId;
    }

    public function shares(float $netIncome): array
    {
        $this->assertIsolated();

        return [
            ['label' => 'Synthetic recipient A', 'amount' => $netIncome * 0.25, 'basis' => '25%'],
            ['label' => 'Synthetic recipient B', 'amount' => $netIncome * 0.5, 'basis' => '50%'],
        ];
    }
}
