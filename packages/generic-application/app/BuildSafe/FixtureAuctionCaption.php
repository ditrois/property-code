<?php

declare(strict_types=1);

namespace App\BuildSafe;

use App\Models\Auction;
use LogicException;

/** This proof does not ship the private caption builder or use contact details. */
final class FixtureAuctionCaption
{
    public static function overlayLines(Auction $lot, ?string $contact): array
    {
        return [self::caption($lot, $contact)];
    }

    public static function caption(Auction $lot, ?string $contact): string
    {
        if ($contact !== null || ! str_starts_with($lot->title, 'Synthetic Publish ')) {
            throw new LogicException('Only synthetic auction copy may be formatted.');
        }

        return $lot->title;
    }
}
