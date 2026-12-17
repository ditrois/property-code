<?php

declare(strict_types=1);

namespace App\BuildSafe\Recurring;

use App\Models\RecurringIssueRun;
use Carbon\CarbonImmutable;
use LogicException;
use RuntimeException;

/** In-memory transport; no HTTP client, secrets, comments, or host access. */
final class RecurringGitHubClient
{
    public const REPOSITORY = 'example-build-fixtures/synthetic-issues';

    public int $createCalls = 0;

    /** false = normal; true = recorded creation followed by a lost response. */
    public bool $loseNextResponse = false;

    public bool $hideIssues = false;

    private array $items = [];

    public function issues(string $repository, string $state, bool $fresh = false): array
    {
        $this->checkRepository($repository);
        if ($state !== 'all') {
            throw new LogicException('Fixture expects inclusive reconciliation reads.');
        }

        return $this->hideIssues ? [] : array_values($this->items);
    }

    public function create(string $repository, array $payload): string
    {
        $this->checkRepository($repository);
        if (! preg_match('/occurrence=(\S+) -->$/', $payload['body'], $marker)
            || ! RecurringIssueRun::query()->where('repository', $repository)
                ->where('task_id', 'synthetic.daily-review')->where('scope', 'fixture')
                ->where('occurrence_at', CarbonImmutable::parse($marker[1])->utc()->format('Y-m-d H:i:s'))
                ->where('status', 'processing')->whereNotNull('post_attempted_at')->exists()) {
            throw new LogicException('Fixture observed a write before the durable claim.');
        }
        $number = ++$this->createCalls;
        $this->items[$number] = [
            'number' => $number, 'state' => 'open', 'title' => $payload['title'], 'body' => $payload['body'],
            'labels' => $payload['labels'], 'assignees' => [],
        ];
        if ($this->loseNextResponse) {
            $this->loseNextResponse = false;

            throw new RuntimeException('Synthetic response lost after recording the issue.');
        }

        return "https://github.com/{$repository}/issues/{$number}";
    }

    public function closeFixtureIssue(int $number): void
    {
        if (! isset($this->items[$number])) {
            throw new LogicException('Unknown fixture issue.');
        }
        $this->items[$number]['state'] = 'closed';
    }

    private function checkRepository(string $repository): void
    {
        if ($repository !== self::REPOSITORY) {
            throw new LogicException('Repository is outside the synthetic fixture scope.');
        }
    }
}
