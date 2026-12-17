<?php

namespace App\BuildSafe\Recurring;

use RuntimeException;

class RecurringTaskCatalog
{
    public function __construct(private readonly ?RecurringTaskSource $source = null) {}

    public function all(): array
    {
        $source = $this->source ?? new RecurringTaskSource();
        $tasks = [];
        foreach (['admin', 'products', 'web'] as $catalog) {
            foreach ($source->manifest($catalog) as $task) {
                if (! is_array($task) || ! is_string($task['id'] ?? null) || trim($task['id']) === '') {
                    throw new RuntimeException('Recurring task identity must be a nonempty string.');
                }
                if (isset($tasks[$task['id']])) {
                    throw new RuntimeException('Duplicate recurring task ID: '.$task['id']);
                }
                $tasks[$task['id']] = $task;
            }
        }

        return array_values($tasks);
    }
}
