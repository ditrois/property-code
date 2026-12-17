<?php

declare(strict_types=1);

namespace App\BuildSafe;

use App\Contracts\CatalogueModelWrites;
use App\Models\Auction;
use Closure;
use LogicException;

/** SQLite-only persistence adapter; the operating approval and posting hooks are not installed. */
final class FixtureAuctionWrites implements CatalogueModelWrites
{
    public function registerPropertyHooks(): void
    {
        throw new LogicException('Property write hooks are not part of this fixture.');
    }

    public function registerAuctionHooks(): void {}

    public function saveAuction(Auction $auction, Closure $persist): bool
    {
        $connection = $auction->getConnection();
        $externalId = $auction->external_id;
        if ($externalId === null && $auction->exists && app()->environment('testing')
            && $connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:') {
            // The native photo-sweep command loads only id/title/photos/payload.
            // Re-read its fixture identity instead of accepting an arbitrary id.
            $externalId = $connection->table('auctions')->where('id', $auction->id)->value('external_id');
        }
        if (! app()->environment('testing') || $connection->getDriverName() !== 'sqlite'
            || $connection->getDatabaseName() !== ':memory:' || ! str_starts_with((string) $externalId, 'fixture-')) {
            throw new LogicException('Only synthetic auctions in an in-memory SQLite database are supported.');
        }
        if (! $auction->exists && empty($auction->slug)) {
            $auction->slug = Auction::generateUniqueSlug($auction->title, $auction->external_id);
        }

        return $persist();
    }
}
