<?php

namespace App\BuildSafe\Exports;

use App\Models\Property;
use App\BuildSafe\FixtureLedgerState as RecurringIssueState;
use App\BuildSafe\Exports\FixtureIssueCreator as GitHubIssueCreator;
use App\Services\Rumah123ExportBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Exactly-once intent, not exactly-once HTTP: uncertain writes reconcile, never blindly retry. */
class Rumah123UploadOutbox
{
    public const KEY = 'rumah123-upload-outbox-v1';

    public const SOURCE_GUARD = 'rumah123-export-relevant-source-v2';

    public function summary(): array
    {
        $state = RecurringIssueState::where('key', self::KEY)->first()?->payload ?? [];
        $operations = collect($state['operations'] ?? []);

        return ['version' => self::KEY, 'source_guard' => self::SOURCE_GUARD, 'read_only' => true, 'bindings' => count($state['requests'] ?? []),
            'counts' => $operations->countBy('state')->all(),
            'unconfirmed' => $operations->filter(fn ($op) => $op['state'] === 'unconfirmed')->map(fn ($op, $id) => [
                'operation_id' => $id, 'marker' => $op['marker'], 'repository' => $op['repository'],
                'agent_id' => $op['agent_id'], 'property_keys' => array_keys($op['sources']),
                'issue_url' => $op['issue_url'], 'post_started_at' => $op['post_started_at'],
            ])->values()->all()];
    }

    public function run(Collection $properties, callable $prepare, GitHubIssueCreator $creator): void
    {
        $token = trim((string) config('rumah123.github_token'));
        $agent = trim((string) config('rumah123.portal_account_id'));
        $repo = (string) config('rumah123.github_repo');
        if ($token === '') {
            Log::warning('Rumah123 upload issue skipped: GitHub token missing.');

            return;
        }
        if (! preg_match('/^[1-9][0-9]*$/', $agent)) {
            throw new RuntimeException('Exact Rumah123 agent ID is required before export issue creation.');
        }
        // Longer than the job timeout. All single/bulk jobs share the same durable identity guard.
        Cache::lock(self::KEY, 1900)->block(5, function () use ($properties, $prepare, $creator, $token, $agent, $repo) {
            $github = new FixtureExportTransport($token);
            $issues = $github->issues($repo, 'all', true);
            $state = RecurringIssueState::where('key', self::KEY)->first()?->payload ?? ['requests' => [], 'operations' => []];
            $selected = $properties->mapWithKeys(fn ($p) => [$agent.':'.$p->id => $p]);

            foreach ($state['operations'] as $id => $operation) {
                if ($operation['state'] !== 'unconfirmed' || ! array_intersect(array_keys($operation['sources']), $selected->keys()->all())) {
                    continue;
                }
                if ($operation['repository'] !== $repo) {
                    throw new RuntimeException('Unconfirmed upload intent belongs to another repository; reconcile manually.');
                }
                $matches = $operation['issue_url'] === null
                    ? array_values(array_filter($issues, fn ($issue) => str_contains($issue['body'] ?? '', $operation['marker'])))
                    : array_values(array_filter($github->comments($repo, $this->number($repo, $operation['issue_url'])), fn ($comment) => str_contains($comment['body'], $operation['marker'])));
                if (count($matches) !== 1) {
                    Log::warning('Rumah123 upload POST remains unconfirmed; no repeat POST.', ['operation_id' => $id, 'matches' => count($matches)]);

                    return;
                }
                $url = $operation['issue_url'] ?? 'https://github.com/'.$repo.'/issues/'.$matches[0]['number'];
                $this->confirm($state, $id, $url);
            }

            $groups = [];
            foreach ($selected as $key => $property) {
                $request = $state['requests'][$key] ?? null;
                if ($request && ($request['repository'] ?? $repo) !== $repo) {
                    throw new RuntimeException('Upload property/account binding belongs to another repository.');
                }
                if (! $request) {
                    $matches = array_values(array_filter($issues, fn ($issue) => $this->matchesProperty($issue, $agent, $property)));
                    if (count($matches) > 1) {
                        throw new RuntimeException('Multiple existing Rumah123 upload issues match this property/account; preserve and reconcile before creating anything.');
                    }
                    if ($matches) {
                        $request = ['repository' => $repo, 'issue_url' => 'https://github.com/'.$repo.'/issues/'.$matches[0]['number'],
                            'source_hash' => null, 'expires_at' => null, 'adopted_at' => now()->utc()->toIso8601String()];
                        $state['requests'][$key] = $request;
                        $this->persist($state);
                    }
                }
                $hash = $this->fingerprint($property);
                if (($request['source_hash'] ?? null) === $hash && ($request['expires_at'] ?? '') > now()->utc()->toIso8601String()) {
                    continue;
                }
                $url = $request['issue_url'] ?? '';
                if ($url !== '' && ! collect($issues)->contains(fn ($issue) => $issue['number'] === $this->number($repo, $url))) {
                    throw new RuntimeException('Bound upload issue is absent from complete GitHub lookup; no replacement issue.');
                }
                $groups[$url][$key] = $property;
            }

            foreach ($groups as $url => $group) {
                $id = (string) Str::uuid();
                $sources = collect($group)->map(fn ($p) => $this->fingerprint($p))->all();
                $operation = ['repository' => $repo, 'agent_id' => $agent, 'sources' => $sources,
                    'issue_url' => $url === '' ? null : $url, 'state' => 'preparing',
                    'marker' => '<!-- rumah123-upload-operation:'.$id.' -->', 'created_at' => now()->utc()->toIso8601String()];
                $state['operations'][$id] = $operation;
                $this->persist($state);
                $export = $prepare(collect(array_values($group)));
                if ($export === null) {
                    $state['operations'][$id]['state'] = 'source_blocked';
                    $this->persist($state);

                    continue;
                }
                foreach ($group as $key => $property) {
                    $fresh = Property::with(['category', 'location.rumah123Area'])->find($property->id);
                    if (! $fresh || $fresh->status !== 'Published' || $fresh->posted_on_rumah123_at !== null || $this->fingerprint($fresh) !== $sources[$key]) {
                        $state['operations'][$id]['state'] = 'superseded_before_post';
                        $this->persist($state);

                        return;
                    }
                }
                $markers = collect($group)->map(fn ($p) => $this->propertyMarker($agent, $p->id))->implode("\n");
                $body = $export['body']."\n\n".$markers."\n".$operation['marker'];
                $state['operations'][$id] = array_merge($operation, ['state' => 'unconfirmed',
                    'post_started_at' => now()->utc()->toIso8601String(), 'expires_at' => $export['expires_at'],
                    'body_hash' => hash('sha256', $body)]);
                // Fail closed unless durable intent has independently read back before HTTP.
                $this->persist($state);
                try {
                    if ($url === '') {
                        $result = $creator->create($export['title'], $body, ['rumah123', 'auto-generated', 'AI task']);
                        $this->number($repo, (string) $result);
                        $url = $result;
                    } else {
                        $github->comment($repo, $this->number($repo, $url), $body);
                    }
                    $this->confirm($state, $id, $url);
                } catch (Throwable $error) {
                    // Do not log the body, signed links, token, or transport exception text.
                    Log::warning('Rumah123 upload POST unconfirmed; reconcile marker on the next delivery.', ['operation_id' => $id]);

                    return;
                }
            }
        });
    }

    public function fingerprint(Property $property): string
    {
        // Export cells, authentic media order, issue links and eligibility only.
        // Operational clocks, buyer matching, lister assignments and private facts
        // must not regenerate an otherwise identical still-valid export.
        $attributes = array_intersect_key($property->attributesToArray(), array_flip([
            'id', 'slug', 'status', 'deleted_at', 'posted_on_rumah123_at', 'hide_price',
            'title', 'type', 'harga_jual', 'harga_per', 'luas_tanah', 'luas_bangunan',
            'jumlah_kamar', 'jumlah_kamar_mandi', 'jumlah_lantai', 'carport', 'luas_kamar',
            'daya_listrik', 'air', 'hadap_ke', 'lebar_jalan', 'akses_jalan', 'lebar_depan',
            'panjang', 'hook', 'zona', 'pajak', 'shm_not_provided', 'selling_points',
            'benefit_tambahan', 'detail_lainnya', 'photos', 'photo_denah',
        ]));
        $location = $property->location;
        $chain = [];
        for ($depth = 0; $location && $depth < 8; $depth++, $location = $location->parent) {
            $chain[] = $location->only(['id', 'name', 'parent_id', 'full_path', 'rumah123_code', 'rumah123_area_id']);
        }

        $builder = app(Rumah123ExportBuilder::class);
        $source = ['version' => self::SOURCE_GUARD, 'property' => $attributes,
            'category' => $property->category?->only(['id', 'name', 'full_path']), 'location_chain' => $chain,
            'resolved_area' => $builder->idArea($property, false)];
        if (($revision = $builder->inProgressHomeExportRevision($property)) !== null) {
            $source['row_policy'] = $revision;
        }

        return app(Rumah123Register::class)->version($source);
    }

    private function propertyMarker(string $agent, int $property): string
    {
        return '<!-- rumah123-upload:agent='.$agent.';property='.$property.' -->';
    }

    private function matchesProperty(array $issue, string $agent, Property $property): bool
    {
        $body = $issue['body'] ?? '';
        if (str_contains($body, $this->propertyMarker($agent, $property->id))) {
            return true;
        }
        // Older generated issues did not carry an account ID. Adopt only the canonical
        // historical agent and exact generated property section, never arbitrary mentions.
        if ($agent !== '900002' || str_contains($body, '<!-- rumah123-upload:')) {
            return false;
        }
        $labels = array_map(fn ($label) => is_array($label) ? ($label['name'] ?? '') : $label, $issue['labels']);
        $section = explode('## Properti yang diekspor', $body, 2)[1] ?? '';
        $section = preg_split('/\n## |<!--/', $section, 2)[0];

        return in_array('rumah123', $labels, true) && in_array('auto-generated', $labels, true)
            && (bool) preg_match('/^- \[#'.preg_quote((string) $property->id, '/').' [^\n]+\]\(https?:\/\/[^\s)]+\)/m', $section);
    }

    private function number(string $repository, string $url): int
    {
        if (! preg_match('#^https://github\.com/'.preg_quote($repository, '#').'/issues/([1-9][0-9]*)$#', $url, $match)) {
            throw new RuntimeException('Exact upload issue URL was not confirmed.');
        }

        return (int) $match[1];
    }

    private function confirm(array &$state, string $id, string $url): void
    {
        $operation = &$state['operations'][$id];
        $this->number($operation['repository'], $url);
        $operation['state'] = 'confirmed';
        $operation['issue_url'] = $url;
        $operation['confirmed_at'] = now()->utc()->toIso8601String();
        foreach ($operation['sources'] as $key => $hash) {
            $state['requests'][$key] = array_merge($state['requests'][$key] ?? [], [
                'repository' => $operation['repository'], 'issue_url' => $url, 'source_hash' => $hash,
                'expires_at' => $operation['expires_at'], 'last_operation_id' => $id]);
        }
        $this->persist($state);
    }

    private function persist(array $payload): void
    {
        RecurringIssueState::updateOrCreate(['key' => self::KEY], ['payload' => $payload]);
        $readback = RecurringIssueState::where('key', self::KEY)->firstOrFail()->payload;
        $hash = app(Rumah123Register::class);
        if ($hash->version($payload) !== $hash->version($readback)) {
            throw new RuntimeException('Upload outbox persistence did not read back; no HTTP write is permitted.');
        }
    }
}
