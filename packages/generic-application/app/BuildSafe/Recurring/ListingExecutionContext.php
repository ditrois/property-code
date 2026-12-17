<?php

declare(strict_types=1);

namespace App\BuildSafe\Recurring;

use Carbon\CarbonImmutable;
use LogicException;

final class ListingExecutionContext
{
    public function append(array $task, CarbonImmutable $due, string $body): string
    {
        if ($task['id'] !== 'synthetic.daily-review') {
            throw new LogicException('Production listing context is not installed.');
        }

        return $body;
    }
}
