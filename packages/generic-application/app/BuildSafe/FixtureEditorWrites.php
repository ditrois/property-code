<?php

declare(strict_types=1);

namespace App\BuildSafe;

use App\Contracts\CatalogueModelWrites;
use App\Models\Auction;
use App\Models\Property;
use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Standalone test adapter. No publication, queues, marketplace or storage integrations. */
final class FixtureEditorWrites implements CatalogueModelWrites
{
    public function registerPropertyHooks(): void
    {
        Property::saving(static function (Property $record): void {
            self::assertLocal($record);
            if (empty($record->slug)) {
                $record->slug = Property::generateUniqueSlug($record->title, $record->getKey());
            }
        });
    }

    public function registerAuctionHooks(): void {}

    public function saveAuction(Auction $auction, Closure $persist): bool
    {
        self::assertLocal($auction);
        if (! str_starts_with((string) $auction->external_id, 'fixture-editor-')) {
            throw new LogicException('Unexpected non-fixture auction identifier.');
        }
        if (empty($auction->slug)) {
            $auction->slug = Auction::generateUniqueSlug($auction->title, $auction->external_id, $auction->getKey());
        }

        return $persist();
    }

    private static function assertLocal(Model $record): void
    {
        $db = $record->getConnection();
        if (! app()->environment('testing') || $db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:'
            || ! str_starts_with((string) $record->title, 'Synthetic Editor ')) {
            throw new LogicException('Only synthetic editor records in in-memory SQLite are writable.');
        }
    }
}
