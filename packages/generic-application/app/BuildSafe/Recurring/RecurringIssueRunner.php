<?php

namespace App\BuildSafe\Recurring;

use App\Models\RecurringIssueRun;
use App\Services\FbMarketplaceWorkflow;
use App\Services\SalesCars\CarInventory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

class RecurringIssueRunner
{
    public function __construct(private RecurringTaskRenderer $renderer, private RecurringGitHubClient $github) {}

    public function run(array $task, CarbonImmutable $due, bool $dryRun = false): array
    {
        $id = $task['id'] ?? null;
        $repository = $task['repository'] ?? null;
        if (! is_string($id) || $id === '' || strlen($id) > 120 || ! is_string($repository)) {
            throw new InvalidArgumentException('Recurring task identity is invalid.');
        }

        $due = $due->utc()->startOfMinute();
        if ($dryRun) {
            return $this->runScopes($task, $due, true);
        }

        $lock = Cache::lock('recurring-issues:'.hash('sha256', $id), 3600);
        if (! $lock->get()) {
            return [['task' => $id, 'status' => 'locked', 'scope' => null]];
        }

        try {
            return $this->runScopes($task, $due, false);
        } finally {
            $lock->release();
        }
    }

    private function runScopes(array $task, CarbonImmutable $due, bool $dryRun): array
    {
        $started = $this->monotonicTime();
        $taskRun = $dryRun ? null : $this->record($task, '_task', $due);
        if ($taskRun && in_array($taskRun->status, ['created', 'skipped'], true)) {
            return [['task' => $task['id'], 'scope' => '_task', 'status' => 'skipped', 'reason' => 'Task occurrence is already complete.']];
        }
        if ($taskRun?->next_retry_at?->isFuture()) {
            return [['task' => $task['id'], 'scope' => '_task', 'status' => 'retry_pending']];
        }
        $taskRun?->increment('attempts');

        $renderRun = $dryRun ? null : RecurringIssueRun::query()->where('task_id', $task['id'])->where('scope', '_render')
            ->where('occurrence_at', $due->format('Y-m-d H:i:s'))->first();
        if ($renderRun?->next_retry_at?->isFuture()) {
            return [['task' => $task['id'], 'scope' => '_render', 'status' => 'retry_pending']];
        }
        try {
            if (! $dryRun && $task['id'] === SalesCarTaskRenderer::TASK) {
                app(CarInventory::class)->sync();
            }
            if (array_key_exists('estimate_hours', $task)) {
                app(RecurringIssueProjectEstimate::class)->validate($task['estimate_hours']);
            }
            $payloads = $this->renderer->render($task, $due);
            foreach ($payloads as &$payload) {
                $payload['body'] = app(ListingExecutionContext::class)->append($task, $due, $payload['body']);
            }
            unset($payload);
            $seen = [];
            foreach ($payloads as $payload) {
                $scope = $payload['scope'] ?? null;
                if (! is_string($scope) || $scope === '' || str_starts_with($scope, '_') || strlen($scope) > 120 || isset($seen[$scope])) {
                    throw new InvalidArgumentException('Recurring payload scopes must be unique, nonempty strings of at most 120 bytes.');
                }
                $seen[$scope] = true;
            }
            $renderRun?->update(['status' => 'skipped', 'last_error' => null, 'next_retry_at' => null]);
        } catch (Throwable $error) {
            if (! $dryRun) {
                $run = $this->record($task, '_render', $due);
                $run->increment('attempts');
                $this->fail($run, $error);
                $this->fail($taskRun, $error);
            }

            return [['task' => $task['id'], 'scope' => '_render', 'status' => 'failed', 'error' => $error->getMessage()]];
        }

        $results = [];
        if ($payloads === []) {
            $emptyRun = $dryRun ? null : $this->record($task, '_empty', $due);
            $results[] = $this->skip($emptyRun, ['task' => $task['id'], 'scope' => '_empty'], 'No eligible issue payloads for this occurrence.', $dryRun);
        }
        foreach ($payloads as $payload) {
            if ($this->monotonicTime() - $started >= 1200) {
                $result = ['task' => $task['id'], 'scope' => $payload['scope']];
                $run = $dryRun ? null : $this->record($task, $payload['scope'], $due);
                if ($run && in_array($run->status, ['created', 'skipped'], true)) {
                    $results[] = $result + ['status' => $run->status, 'issue_url' => $run->issue_url];
                } else {
                    $error = new \RuntimeException('Task reached the 1200-second execution budget; remaining scopes will resume after backoff.');
                    if ($run) {
                        $this->fail($run, $error);
                    }
                    $results[] = $result + ['status' => 'failed', 'error' => $error->getMessage()];
                }
            } else {
                $results[] = $this->runScope($task, $payload, $due, $dryRun);
            }
        }

        if ($taskRun) {
            if (collect($results)->contains(fn ($result) => in_array($result['status'], ['failed', 'retry_pending'], true))) {
                $this->fail($taskRun, new \RuntimeException('One or more task scopes are incomplete; inspect their run records.'));
            } else {
                $taskRun->update(['status' => 'skipped', 'last_error' => 'Task occurrence is complete.', 'next_retry_at' => null]);
            }
        }

        return $results;
    }

    private function runScope(array $task, array $payload, CarbonImmutable $due, bool $dryRun): array
    {
        $scope = $payload['scope'];
        $result = ['task' => $task['id'], 'scope' => $scope];
        $run = $dryRun ? null : $this->record($task, $scope, $due);
        if ($run && in_array($run->status, ['created', 'skipped'], true)) {
            return $result + ['status' => $run->status, 'issue_url' => $run->issue_url, 'reason' => $run->last_error];
        }
        if ($run?->next_retry_at?->isFuture()) {
            return $result + ['status' => 'retry_pending'];
        }

        if ($run) {
            $run->increment('attempts');
            $run->update(['status' => 'processing', 'next_retry_at' => null]);
        }

        try {
            $prefix = $this->markerPrefix($task['id'], $scope);
            $marker = $prefix.$due->format('Y-m-d\TH:i:s\Z').' -->';
            // The durable comment/uncertain-POST machinery also serves weekly
            // maintenance. Never rewrite a human-maintained issue body.
            $appendDaily = ($payload['append_daily_section'] ?? false) === true
                || ($payload['append_occurrence_section'] ?? false) === true;

            // An interrupted/failed POST is not safe to repeat, even if an immediate
            // lookup returns nothing. Persist that state and reconcile all states.
            if ($run) {
                $unconfirmed = RecurringIssueRun::query()->whereIn('task_id', array_merge([$task['id']], $task['supersedes_task_ids'] ?? []))->where('scope', $scope)
                    ->whereNotNull('post_attempted_at')->whereIn('status', ['failed', 'processing'])->get();
                if ($unconfirmed->isNotEmpty()) {
                    $allIssues = $this->github->issues($task['repository'], 'all', true);
                    foreach ($unconfirmed as $previous) {
                        $previousMarker = $this->markerPrefix($previous->task_id, $scope).$previous->occurrence_at->utc()->format('Y-m-d\TH:i:s\Z').' -->';
                        if ($appendDaily && $previous->task_id === $task['id'] && $previous->issue_url !== null) {
                            $number = $this->issueNumber($task['repository'], $previous->issue_url);
                            if (! $this->hasCommentMarker($task['repository'], $number, $previousMarker)) {
                                throw new \RuntimeException('Previous daily comment remains unconfirmed. Automatic POST retry is disabled; reconcile the occurrence manually.');
                            }
                            $previous->update(['status' => 'skipped', 'last_error' => 'Daily section already exists on the previous issue.', 'next_retry_at' => null]);
                            if ($previous->is($run)) {
                                return $result + ['status' => 'skipped', 'issue_url' => $previous->issue_url, 'reconciled' => true];
                            }

                            continue;
                        }
                        $existing = collect($allIssues)->first(fn (array $issue) => str_contains($issue['body'] ?? '', $previousMarker));
                        if ($existing === null) {
                            throw new \RuntimeException('Previous creation remains unconfirmed. Automatic POST retry is disabled; reconcile the occurrence manually.');
                        }
                        $url = $this->issueUrl($task['repository'], $existing);
                        $this->completeIssue($task, $url, $previous, false);
                        if ($previous->is($run)) {
                            return $result + ['status' => 'created', 'issue_url' => $url, 'reconciled' => true];
                        }
                    }
                }
            }

            // Keep uncertain-POST reconciliation above this read-only condition:
            // an empty delta queue must not conceal an earlier interrupted write.
            if (MarketplaceRenewalQueue::supports($task['id'])) {
                $decision = app(MarketplaceRenewalQueue::class)->generationDecision($due, $task['id']);
                if (! $decision['create_task']) {
                    return $this->skip($run, $result, $decision['reason'], $dryRun);
                }
            }
            if ($task['id'] === 'property.recurring-issue-review-rumah123') {
                $decision = app(Rumah123TitlePriceSync::class)->generationDecision(null, $due);
                if (! $decision['create_task']) {
                    return $this->skip($run, $result, $decision['reason'], $dryRun);
                }
            }
            // Only actionable source changes may create the hourly update task.
            // Never apply an update-only condition to new-property posting issues.
            if ($task['id'] === 'property.marketplace-title-updates') {
                $decision = app(FbMarketplaceWorkflow::class)->updateIssueDecision();
                if (! $decision['allow_update_issue']) {
                    return $this->skip($run, $result, $decision['reason'], $dryRun);
                }
            }

            if (! empty($payload['skip_reason'])) {
                return $this->skip($run, $result, (string) $payload['skip_reason'], $dryRun);
            }

            $allIssues = $this->github->issues($task['repository'], 'all');
            // A retired family's unfinished/renamed issue is not completion.
            // Migrate its work explicitly before starting a replacement family.
            foreach ($allIssues as $issue) {
                if ($issue['state'] === 'open' && ! str_contains($issue['body'] ?? '', $prefix)
                    && (collect($task['supersedes_task_ids'] ?? [])->contains(fn ($legacy) => str_contains($issue['body'] ?? '', $this->markerPrefix($legacy, $scope)))
                        || collect($task['supersedes_title_prefixes'] ?? [])->contains(fn ($title) => str_starts_with($issue['title'], $title)))) {
                    $url = $this->issueUrl($task['repository'], $issue);

                    return $this->skip($run, $result + ['issue_url' => $url], 'Superseded task still open; migrate its remaining work before creating maintenance issue.', $dryRun);
                }
            }
            $previousOpen = null;
            foreach ($allIssues as $issue) {
                $sameOccurrence = str_contains($issue['body'] ?? '', $marker);
                // Legacy Actions issues do not contain our marker. A static title
                // alone is insufficient: it must belong to this due occurrence.
                $legacyOccurrence = $issue['title'] === ($payload['title'] ?? null)
                    && $this->matchesGuard($issue, $payload['guard'] ?? [])
                    && isset($issue['created_at'])
                    && CarbonImmutable::parse($issue['created_at'])->utc()->greaterThanOrEqualTo($due);
                if ($sameOccurrence || $legacyOccurrence) {
                    $url = $this->issueUrl($task['repository'], $issue);
                    $this->completeIssue($task, $url, $run, $dryRun);

                    return $result + ['status' => $dryRun ? 'would_skip' : 'created', 'issue_url' => $url, 'reconciled' => true];
                }
                $matchesScope = str_contains($issue['body'] ?? '', $prefix) || $this->matchesGuard($issue, $payload['guard'] ?? []);
                if ($appendDaily && $matchesScope) {
                    // A restored ledger must also reconcile dated comments, including
                    // a tracking issue closed after today's report was submitted.
                    if (($issue['state'] === 'open' || ! isset($issue['updated_at']) || CarbonImmutable::parse($issue['updated_at'])->utc()->greaterThanOrEqualTo($due))
                        && $this->hasCommentMarker($task['repository'], $issue['number'], $marker)) {
                        $url = $this->issueUrl($task['repository'], $issue);
                        $run?->update(['issue_url' => $url]);

                        return $this->skip($run, $result + ['issue_url' => $url, 'reconciled' => true], 'Daily section already exists on the previous issue.', $dryRun);
                    }
                    if ($issue['state'] === 'open') {
                        $previousOpen ??= $issue;
                    }
                } elseif (($payload['guard']['include_closed'] ?? false) === true && $matchesScope) {
                    $url = $this->issueUrl($task['repository'], $issue);
                    $run?->update(['issue_url' => $url]);

                    return $this->skip($run, $result + ['issue_url' => $url], 'An issue for this reporting period already exists.', $dryRun);
                } elseif ($issue['state'] === 'open' && $matchesScope) {
                    $reference = $task['id'] === SalesCarTaskRenderer::TASK ? ['issue_url' => $this->issueUrl($task['repository'], $issue)] : [];

                    return $this->skip($run, $result + $reference, 'A previous issue for this task scope is still open.', $dryRun);
                }
            }

            if ($previousOpen !== null) {
                return $this->appendDailySection($task, $payload, $previousOpen, $marker, $run, $result, $dryRun);
            }

            if (! is_string($payload['title'] ?? null) || trim($payload['title']) === '' || ! is_string($payload['body'] ?? null)) {
                throw new InvalidArgumentException('Recurring issue title and body must be strings.');
            }

            $request = [
                'title' => $payload['title'],
                'body' => rtrim($payload['body'])."\n\n".$marker,
                'labels' => $payload['labels'] ?? [],
                'assignees' => $payload['assignees'] ?? [],
            ];
            foreach (['labels', 'assignees'] as $field) {
                if (! is_array($request[$field]) || ! array_is_list($request[$field])
                    || array_filter($request[$field], fn ($value) => ! is_string($value) || trim($value) === '')) {
                    throw new InvalidArgumentException("Recurring issue {$field} must be a list of nonempty strings.");
                }
            }
            if (mb_strlen($request['title']) > 256 || mb_strlen($request['body']) > 65536) {
                throw new InvalidArgumentException('Recurring issue title or body exceeds GitHub limits.');
            }
            // Work can be resolved while fully paginating GitHub. Recheck before
            // claiming a POST, without touching the source or any existing issue.
            if ($task['id'] === 'property.marketplace-title-updates') {
                $decision = app(FbMarketplaceWorkflow::class)->updateIssueDecision();
                if (! $decision['allow_update_issue']) {
                    return $this->skip($run, $result, $decision['reason'], $dryRun);
                }
            }
            if ($dryRun) {
                return $result + ['status' => 'would_create', 'repository' => $task['repository'], 'payload' => $request];
            }

            if ($task['id'] === SalesCarTaskRenderer::TASK) {
                $fresh = app(SalesCarTaskRenderer::class)->render($task, $due)[0];
                if (($fresh['queue_hash'] ?? null) !== ($payload['queue_hash'] ?? null)) {
                    throw new \RuntimeException('Car inventory changed during issue discovery; re-render before creating.');
                }
            }

            // Save BEFORE POST, so a killed process still cannot create twice.
            // The conditional update is a second line of defence if a cache lease
            // expires while a slow process is still performing GET requests.
            $claimed = RecurringIssueRun::query()->whereKey($run->id)->whereNull('post_attempted_at')
                ->update(['post_attempted_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s')]);
            if ($claimed !== 1) {
                throw new \RuntimeException('Another process already claimed issue creation; reconcile instead of posting again.');
            }
            $url = $this->github->create($task['repository'], $request);
            $this->completeIssue($task, $url, $run, false);

            return $result + ['status' => 'created', 'issue_url' => $url];
        } catch (Throwable $error) {
            if ($run) {
                $this->fail($run, $error);
            }

            return $result + ['status' => 'failed', 'error' => $error->getMessage()];
        }
    }

    private function completeIssue(array $task, string $url, ?RecurringIssueRun $run, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }
        // Keep the confirmed issue URL before metadata writes. If they fail,
        // the occurrence marker reconciles this issue instead of creating again.
        $run?->update(['issue_url' => $url]);
        if (array_key_exists('estimate_hours', $task)) {
            app(RecurringIssueProjectEstimate::class)->sync($task['repository'], $url, $task['estimate_hours']);
        }
        $run?->update(['status' => 'created', 'issue_url' => $url, 'last_error' => null, 'next_retry_at' => null]);
    }

    private function record(array $task, string $scope, CarbonImmutable $due): RecurringIssueRun
    {
        return RecurringIssueRun::firstOrCreate([
            'task_id' => $task['id'],
            'scope' => $scope,
            'occurrence_at' => $due->format('Y-m-d H:i:s'),
        ], ['repository' => $task['repository'], 'status' => 'processing']);
    }

    private function appendDailySection(array $task, array $payload, array $issue, string $marker, ?RecurringIssueRun $run, array $result, bool $dryRun): array
    {
        if (! is_string($payload['body'] ?? null) || trim($payload['body']) === '') {
            throw new InvalidArgumentException('Daily section body must be a nonempty string.');
        }
        $body = rtrim($payload['body'])."\n\n".$marker;
        if (mb_strlen($body) > 65536) {
            throw new InvalidArgumentException('Daily section exceeds GitHub limits.');
        }
        $url = $this->issueUrl($task['repository'], $issue);
        if ($dryRun) {
            return $result + ['status' => 'would_update', 'issue_url' => $url, 'body' => $body];
        }
        $fresh = $this->github->issue($task['repository'], $issue['number']);
        if ($fresh['state'] !== 'open') {
            return $this->skip($run, $result + ['issue_url' => $url], 'Previous issue closed during reconciliation; no replacement is created in this occurrence.', false);
        }
        if ($this->hasCommentMarker($task['repository'], $issue['number'], $marker)) {
            $run->update(['issue_url' => $url]);

            return $this->skip($run, $result + ['issue_url' => $url], 'Daily section already exists on the previous issue.', false);
        }
        // Persist the target BEFORE POST. Ambiguous responses are reconciled by
        // marker, never retried blindly. Comments preserve human body edits.
        $claimed = RecurringIssueRun::query()->whereKey($run->id)->whereNull('post_attempted_at')
            ->update(['post_attempted_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'), 'issue_url' => $url]);
        if ($claimed !== 1) {
            throw new \RuntimeException('Another process already claimed the daily comment; reconcile instead of posting again.');
        }
        $commentUrl = $this->github->comment($task['repository'], $issue['number'], $body);

        return $this->skip($run, $result + ['issue_url' => $url, 'comment_url' => $commentUrl], 'A previous issue for this task scope is still open. Daily section added.', false);
    }

    private function hasCommentMarker(string $repository, int $number, string $marker): bool
    {
        return collect($this->github->comments($repository, $number))->contains(fn (array $comment) => str_contains($comment['body'], $marker));
    }

    private function issueNumber(string $repository, string $url): int
    {
        $url = SeratusRepositoryRename::issueUrl($repository, $url);
        if (! preg_match('#^https://github\\.com/'.preg_quote($repository, '#').'/issues/([1-9][0-9]*)$#', $url, $match)) {
            throw new InvalidArgumentException('Recorded daily issue URL is invalid.');
        }

        return (int) $match[1];
    }

    private function matchesGuard(array $issue, array $guard): bool
    {
        $labels = $guard['labels'] ?? [];
        $titlePrefix = $guard['title_prefix'] ?? null;
        $assignee = $guard['assignee'] ?? null;
        $bodyContains = $guard['body_contains'] ?? null;
        $titleContainsAny = $guard['title_contains_any'] ?? [];
        if ($labels === [] && ! $titlePrefix && ! $assignee && ! $bodyContains && $titleContainsAny === []) {
            return false;
        }

        $issueLabels = array_map(fn ($label) => strtolower(is_array($label) ? ($label['name'] ?? '') : $label), $issue['labels']);
        foreach ($labels as $label) {
            if (! in_array(strtolower($label), $issueLabels, true)) {
                return false;
            }
        }
        if ($titlePrefix && ! str_starts_with($issue['title'], $titlePrefix)) {
            return false;
        }
        if ($titleContainsAny !== [] && ! collect($titleContainsAny)->contains(fn ($text) => str_contains($issue['title'], $text))) {
            return false;
        }
        if ($bodyContains && ! str_contains($issue['body'] ?? '', $bodyContains)) {
            return false;
        }
        if ($assignee && ! collect($issue['assignees'])->contains(fn ($user) => strtolower($user['login'] ?? '') === strtolower($assignee))) {
            return false;
        }

        return true;
    }

    private function markerPrefix(string $taskId, string $scope): string
    {
        return '<!-- recurring-issue task='.rawurlencode($taskId).' scope='.rawurlencode($scope).' occurrence=';
    }

    private function issueUrl(string $repository, array $issue): string
    {
        return 'https://github.com/'.$repository.'/issues/'.$issue['number'];
    }

    private function skip(?RecurringIssueRun $run, array $result, string $reason, bool $dryRun): array
    {
        $run?->update(['status' => 'skipped', 'last_error' => $reason, 'next_retry_at' => null]);

        return $result + ['status' => $dryRun ? 'would_skip' : 'skipped', 'reason' => $reason];
    }

    private function fail(RecurringIssueRun $run, Throwable $error): void
    {
        $run->update([
            'status' => 'failed',
            'last_error' => mb_substr($error->getMessage(), 0, 4000),
            'next_retry_at' => CarbonImmutable::now('UTC')->addMinutes(max(1, (int) config('recurring_issues.retry_minutes', 5))),
        ]);
    }

    /** Monotonic wall time avoids NTP clock changes and allows deterministic tests. */
    protected function monotonicTime(): float
    {
        return hrtime(true) / 1_000_000_000;
    }
}
