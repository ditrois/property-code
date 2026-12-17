<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Auction;
use Closure;

/** Configured only by the private operating application. */
interface CatalogueModelWrites
{
    public function registerPropertyHooks(): void;

    public function registerAuctionHooks(): void;

    /** @param Closure(): bool $persist */
    public function saveAuction(Auction $auction, Closure $persist): bool;
}
