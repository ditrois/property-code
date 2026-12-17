<?php

declare(strict_types=1);

namespace App\BuildSafe\Recurring;

use LogicException;

final class MarketplaceRenewalQueue
{
    public static function supports(string $taskId): bool
    {
        if ($taskId !== 'synthetic.daily-review') {
            throw new LogicException('Production marketplace queue is not installed.');
        }

        return false;
    }
}
