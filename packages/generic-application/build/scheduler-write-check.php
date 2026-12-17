<?php

declare(strict_types=1);

use App\BuildSafe\Recurring\RecurringGitHubClient;
use App\BuildSafe\Recurring\RecurringIssueRunner;
use App\BuildSafe\Recurring\RecurringTaskRenderer;
use App\BuildSafe\Recurring\RecurringTaskSource;
use App\Models\RecurringIssueRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

return static function (RecurringTaskSource $source, array $task, CarbonImmutable $due): array {
    $github = new RecurringGitHubClient;
    $runner = new RecurringIssueRunner(new RecurringTaskRenderer($source), $github);
    $result = static fn (CarbonImmutable $at, bool $dryRun = false): array => $runner->run($task, $at, $dryRun)[0];
    $clock = static function (CarbonImmutable $at): void {
        CarbonImmutable::setTestNow($at);
        Carbon::setTestNow($at);
    };
    $next = $due->addDay();
    $third = $due->addDays(2);

    try {
        $clock($due);
        verify($result($due, true)['status'] === 'would_create' && $github->createCalls === 0
            && RecurringIssueRun::query()->count() === 0, 'Dry run wrote fixture state or issued a fixture POST');

        $github->loseNextResponse = true;
        $failed = $result($due);
        verify($failed['status'] === 'failed' && $failed['error'] === 'Synthetic response lost after recording the issue.'
            && $github->createCalls === 1, 'Expected an ambiguous result after a durable fixture write');
        $ledger = RecurringIssueRun::query()->where('scope', 'fixture')->sole();
        verify($ledger->post_attempted_at !== null && $ledger->next_retry_at !== null && $ledger->issue_url === null,
            'Ambiguous result lost its durable claim or backoff state');
        verify($result($due)['status'] === 'retry_pending' && $github->createCalls === 1,
            'Scheduler ignored backoff after an ambiguous write');

        $github->hideIssues = true;
        $clock(CarbonImmutable::instance($ledger->fresh()->next_retry_at)->addMinute());
        $unconfirmed = $result($due);
        verify($unconfirmed['status'] === 'failed' && str_contains($unconfirmed['error'], 'remains unconfirmed')
            && $github->createCalls === 1, 'Scheduler reposted while the earlier write was not visible');

        $github->hideIssues = false;
        $clock(CarbonImmutable::instance($ledger->fresh()->next_retry_at)->addMinute());
        $reconciled = $result($due);
        verify($reconciled['status'] === 'created' && ($reconciled['reconciled'] ?? false)
            && $reconciled['issue_url'] === 'https://github.com/'.RecurringGitHubClient::REPOSITORY.'/issues/1'
            && $ledger->fresh()->status === 'created' && $ledger->fresh()->next_retry_at === null
            && $github->createCalls === 1, 'Scheduler did not reconcile the first issue exactly once');
        verify($result($due)['status'] === 'skipped' && $github->createCalls === 1,
            'Replaying a completed occurrence created a second fixture issue');

        $clock($next);
        $open = $result($next);
        verify($open['status'] === 'skipped' && $open['reason'] === 'A previous issue for this task scope is still open.'
            && $github->createCalls === 1, 'Previous-open guard did not block the next occurrence');

        $github->closeFixtureIssue(1);
        $clock($third);
        verify($result($third)['status'] === 'created' && $github->createCalls === 2,
            'After the previous fixture issue closed, a new eligible occurrence was not recorded');
    } finally {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
    }

    return ['dry_run_no_write', 'claim_before_create', 'ambiguous_write_backoff', 'missing_marker_no_repost',
        'marker_reconciled_once', 'completed_occurrence_no_duplicate', 'previous_open_no_duplicate',
        'closed_previous_allows_new_occurrence'];
};
