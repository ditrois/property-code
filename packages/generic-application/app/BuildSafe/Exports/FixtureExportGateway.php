<?php

declare(strict_types=1);

namespace App\BuildSafe\Exports;

use App\BuildSafe\FixtureLedgerState;
use LogicException;
use RuntimeException;

/** Observe fake POSTs in memory only. This object cannot use HTTP or a filesystem. */
final class FixtureExportGateway
{
    public const REPOSITORY = 'example-build-fixtures/synthetic-exports';

    public bool $loseNextCreateResponse = false;

    public bool $hideIssues = false;

    public int $createCount = 0;

    public int $commentCount = 0;

    public array $items = [];

    public array $comments = [];

    public function create(string $title, string $body, array $labels): string
    {
        self::assertPrewrittenIntent($body, null);
        $number = ++$this->createCount;
        $this->items[$number] = ['number' => $number, 'title' => $title, 'body' => $body, 'labels' => $labels, 'state' => 'open'];
        if ($this->loseNextCreateResponse) {
            $this->loseNextCreateResponse = false;

            throw new RuntimeException('Fixture response lost after recording the new issue.');
        }

        return $this->url($number);
    }

    public function addComment(int $number, string $body): string
    {
        if (! isset($this->items[$number])) {
            throw new LogicException('Expected an existing synthetic issue.');
        }
        self::assertPrewrittenIntent($body, $this->url($number));
        $this->comments[$number][] = ['body' => $body];

        return $this->url($number).'#issuecomment-'.(++$this->commentCount);
    }

    private function url(int $number): string
    {
        return 'https://github.com/'.self::REPOSITORY.'/issues/'.$number;
    }

    private static function assertPrewrittenIntent(string $body, ?string $issue): void
    {
        $state = FixtureLedgerState::query()->where('key', Rumah123UploadOutbox::KEY)->sole()->payload;
        $matches = array_filter($state['operations'], static fn (array $operation): bool => $operation['state'] === 'unconfirmed'
            && $operation['repository'] === self::REPOSITORY && $operation['issue_url'] === $issue
            && str_contains($body, $operation['marker']) && $operation['body_hash'] === hash('sha256', $body));
        if (count($matches) !== 1) {
            throw new LogicException('The intended fixture write was not recorded exactly once before dispatch.');
        }
    }
}
