<?php

declare(strict_types=1);

namespace App\BuildSafe\Recurring;

use Carbon\CarbonImmutable;
use LogicException;

final class RecurringTaskRenderer
{
    public function __construct(private readonly RecurringTaskSource $source) {}

    public function render(array $task, CarbonImmutable $due): array
    {
        if ($task['id'] !== 'synthetic.daily-review' || $task['repository'] !== RecurringGitHubClient::REPOSITORY
            || $task['body_template'] !== 'admin/synthetic-review.md') {
            throw new LogicException('Only the pinned synthetic task may render.');
        }

        return [[
            'scope' => 'fixture', 'title' => 'Synthetic review', 'body' => $this->source->template($task['body_template']),
            'labels' => ['fixture'], 'assignees' => [],
        ]];
    }
}
