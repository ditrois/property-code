<?php

declare(strict_types=1);

use App\BuildSafe\FixtureBufferTransport;
use App\BuildSafe\FixtureAuctionWrites;
use App\Contracts\CatalogueModelWrites;
use App\Jobs\ReconcileAuctionSocialQueue;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Services\Lelang\AuctionSocialQueue;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

return static function (Connection $db): array {
    verify($db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:'
        && BufferPost::query()->count() === 0 && ! app()->bound(CatalogueModelWrites::class),
        'Buffer proof requires an empty in-memory post table and no operating write adapter');
    app()->instance(CatalogueModelWrites::class, new FixtureAuctionWrites);
    $buffer = new FixtureBufferTransport;
    app()->instance(FixtureBufferTransport::class, $buffer);
    $console = app(ConsoleKernel::class);
    $worker = static function (Auction $lot): void {
        app()->call([new ReconcileAuctionSocialQueue($lot->id), 'handle']);
    };
    $makeAccount = static fn (string $name): BufferAccount => BufferAccount::create([
        'user_id' => 1, 'name' => 'Synthetic Buffer '.$name, 'access_token' => bin2hex(random_bytes(12)),
    ]);
    $makeLot = static function (string $slug) use ($db): Auction {
        $id = $db->table('auctions')->insertGetId([
            'title' => 'Synthetic Buffer '.$slug, 'slug' => 'fixture-buffer-'.$slug,
            'external_id' => 'fixture-buffer-'.$slug, 'harga_limit' => 125_000_000,
            'status' => Auction::STATUS_ACTIVE, 'social_posting_enabled' => false, 'social_review_status' => 'blocked',
            'social_cleanup_status' => 'pending',
        ]);

        return Auction::findOrFail($id);
    };
    $post = static function (Auction $lot, BufferAccount $account, array $fields) use ($db): BufferPost {
        if (array_key_exists('channel_results', $fields)) {
            $fields['channel_results'] = json_encode($fields['channel_results'], JSON_THROW_ON_ERROR);
        }
        $id = $db->table('buffer_posts')->insertGetId($fields + [
            'auction_id' => $lot->id, 'buffer_account_id' => $account->id, 'status' => BufferPost::STATUS_POSTED,
        ]);

        return BufferPost::findOrFail($id);
    };
    $result = static fn (BufferPost $post, int $idx = 0): array => $post->fresh()->channel_results[$idx] ?? [];
    $channel = static fn (string $id): array => ['postId' => $id, 'channelId' => 'fixture-channel'];
    $scheduled = ['status' => 'scheduled', 'allowedActions' => ['deletePost']];
    $sent = ['status' => 'sent', 'allowedActions' => ['deletePost'], 'externalLink' => 'https://sent.fixture.invalid/post'];
    $a = $makeAccount('A');
    $b = $makeAccount('B');

    $mixed = $makeLot('mixed');
    $item = $post($mixed, $a, [
        'buffer_update_id' => 'fixture-queued', 'channel_results' => [
            $channel('fixture-queued'), $channel('fixture-sent'), $channel('fixture-no-permission'),
            $channel('fixture-already-handled') + ['nativeDeletedAt' => '2026-12-01T00:00:00Z'],
        ],
    ]);
    $buffer->remote[$a->id] = [
        'fixture-queued' => $scheduled, 'fixture-sent' => $sent,
        'fixture-no-permission' => ['status' => 'queued', 'allowedActions' => []],
    ];
    $buffer->remote[$b->id] = ['fixture-queued' => $scheduled];
    $worker($mixed);
    verify($buffer->deleted === [[$a->id, 'fixture-queued']]
        && $buffer->lookups === [[$a->id, ['fixture-queued', 'fixture-sent', 'fixture-no-permission']]]
        && isset($buffer->remote[$b->id]['fixture-queued']),
        'Worker cancelled the wrong synthetic account, queried a resolved ID or repeated a legacy ID');
    verify(isset($result($item)['approvalCancelledAt'])
        && isset($result($item, 1)['approvalRemovalReviewRequiredAt']) && $result($item, 1)['externalLink'] === $sent['externalLink']
        && isset($result($item, 2)['approvalRemovalReviewRequiredAt'])
        && ! isset($result($item, 1)['approvalCancelledAt']) && ! isset($result($item, 2)['approvalCancelledAt'])
        && $item->fresh()->status === BufferPost::STATUS_POSTED && $mixed->fresh()->social_cleanup_status === 'manual_required',
        'Sent or unauthorized fixture posts were falsely confirmed cancelled');
    $snapshot = $item->fresh()->channel_results;
    $worker($mixed);
    verify(count($buffer->lookups) === 1 && count($buffer->deleteAttempts) === 1 && $item->fresh()->channel_results === $snapshot,
        'A replay repeated a resolved remote decision');

    $unknown = $makeLot('unknown-id');
    $pending = $post($unknown, $a, ['status' => BufferPost::STATUS_PENDING, 'processing_stage' => 'buffer_api']);
    $worker($unknown);
    verify($pending->fresh()->status === BufferPost::STATUS_HELD && $pending->fresh()->processing_stage === 'approval_removal_review'
        && $unknown->fresh()->social_cleanup_status === 'manual_required' && count($buffer->lookups) === 1,
        'An unconfirmed prior request without an ID was wrongly treated as cancelled');

    $legacy = $makeLot('missing-legacy');
    $item = $post($legacy, $a, ['buffer_update_id' => 'fixture-missing', 'channel_results' => [$channel('fixture-existing')]]);
    $buffer->remote[$a->id]['fixture-existing'] = $scheduled;
    $before = count($buffer->lookups);
    $worker($legacy);
    verify(array_slice($buffer->lookups, $before) === [[$a->id, ['fixture-existing', 'fixture-missing']], [$a->id, ['fixture-existing']]]
        && isset($result($item)['approvalCancelledAt']) && isset($result($item, 1)['approvalRemovalReviewRequiredAt'])
        && ! isset($result($item, 1)['approvalCancelledAt']) && $legacy->fresh()->social_cleanup_status === 'manual_required',
        'A missing legacy ID prevented checking its companion or was reported cancelled');

    $transient = $makeLot('delete-retry');
    $item = $post($transient, $a, ['buffer_update_id' => 'fixture-retry']);
    $buffer->remote[$a->id]['fixture-retry'] = $scheduled;
    $buffer->nextDeleteFailure[$a->id]['fixture-retry'] = 'before';
    $worker($transient);
    verify($transient->fresh()->social_cleanup_status === 'error' && ! isset($result($item)['approvalCancelledAt'])
        && isset($buffer->remote[$a->id]['fixture-retry']), 'Transient failure was reported as a successful cancellation');
    $worker($transient);
    $before = count($buffer->deleteAttempts);
    $worker($transient);
    verify($transient->fresh()->social_cleanup_status === 'complete' && isset($result($item)['approvalCancelledAt'])
        && $item->fresh()->status === BufferPost::STATUS_HELD && count($buffer->deleteAttempts) === $before,
        'The retry did not record one confirmed cancellation and stop');

    $lost = $makeLot('lost-response');
    $item = $post($lost, $a, ['buffer_update_id' => 'fixture-lost']);
    $buffer->remote[$a->id]['fixture-lost'] = $scheduled;
    $buffer->nextDeleteFailure[$a->id]['fixture-lost'] = 'after';
    $before = count($buffer->deleteAttempts);
    $worker($lost);
    verify($lost->fresh()->social_cleanup_status === 'error' && ! isset($result($item)['approvalCancelledAt'])
        && ! isset($buffer->remote[$a->id]['fixture-lost']), 'Lost response or its local uncertainty was not preserved');
    $worker($lost);
    verify($lost->fresh()->social_cleanup_status === 'manual_required' && isset($result($item)['approvalRemovalReviewRequiredAt'])
        && ! isset($result($item)['approvalCancelledAt']) && count($buffer->deleteAttempts) === $before + 1,
        'A disappeared ID after a lost response led to a repeat attempt or claimed confirmation');

    Carbon::setTestNow(Carbon::parse('2026-12-16T09:00:00Z'));
    try {
        $limited = $makeLot('rate-limit');
        $deferred = $makeLot('other-account');
        $limitedPost = $post($limited, $a, ['buffer_update_id' => 'fixture-limited']);
        $deferredPost = $post($deferred, $b, ['buffer_update_id' => 'fixture-deferred']);
        $buffer->remote[$a->id]['fixture-limited'] = $scheduled;
        $buffer->remote[$b->id]['fixture-deferred'] = $scheduled;
        $buffer->nextLookupFailure[$a->id] = 'Fixture HTTP 429: RATE_LIMIT_EXCEEDED';
        $beforeReads = count($buffer->lookups);
        $beforeDeletes = count($buffer->deleteAttempts);
        $worker($limited);
        $worker($deferred);
        verify($console->call('lelang:enforce-social-approval') === 0
            && str_contains($console->output(), 'reconciliation paused'), 'Periodic verifier did not honor the shared cooldown');
        verify(app(AuctionSocialQueue::class)->coolingDown() && count($buffer->lookups) === $beforeReads + 1
            && count($buffer->deleteAttempts) === $beforeDeletes && $limited->fresh()->social_cleanup_status === 'error'
            && $deferred->fresh()->social_cleanup_status === 'pending' && $result($deferredPost) === [],
            'Rate limiting did not pause the other synthetic account or wrote a false result');
        Carbon::setTestNow(Carbon::now()->addMinutes(17));
        $worker($limited);
        $worker($deferred);
        verify(! app(AuctionSocialQueue::class)->coolingDown() && $limited->fresh()->social_cleanup_status === 'complete'
            && $deferred->fresh()->social_cleanup_status === 'complete' && isset($result($limitedPost)['approvalCancelledAt'])
            && isset($result($deferredPost)['approvalCancelledAt']) && count($buffer->deleteAttempts) === $beforeDeletes + 2,
            'Reconciliation did not resume properly after the shared cooldown');
    } finally {
        Carbon::setTestNow();
    }

    $approved = $makeLot('reapproved');
    $fingerprint = $approved->socialApprovalFingerprint();
    $db->table('auctions')->where('id', $approved->id)->update([
        'social_posting_enabled' => true, 'social_review_status' => 'approved',
        'social_review_fingerprint' => $fingerprint, 'social_reviewed_by' => 1, 'social_reviewed_at' => now(),
    ]);
    $old = $post($approved, $a, ['buffer_update_id' => 'fixture-old-material', 'auction_review_fingerprint' => str_repeat('0', 64)]);
    $current = $post($approved, $a, ['buffer_update_id' => 'fixture-current-material', 'auction_review_fingerprint' => $fingerprint]);
    $buffer->remote[$a->id]['fixture-old-material'] = $scheduled;
    $buffer->remote[$a->id]['fixture-current-material'] = $scheduled;
    $before = count($buffer->lookups);
    $worker($approved);
    verify($approved->fresh()->canBePostedToSocialMedia() && isset($result($old)['approvalCancelledAt'])
        && $result($current) === [] && isset($buffer->remote[$a->id]['fixture-current-material'])
        && array_slice($buffer->lookups, $before) === [[$a->id, ['fixture-old-material']]],
        'Reapproval did not retain the current fingerprint or correctly handle stale queued media');

    $backlog = [];
    for ($i = 1; $i <= 10; $i++) {
        $ended = $makeLot('batch-ended-'.$i);
        $db->table('auctions')->where('id', $ended->id)->update(['status' => Auction::STATUS_ENDED]);
        $post($ended, $a, ['status' => BufferPost::STATUS_PENDING]);
        $backlog[] = $ended->id;
    }
    $priority = $makeLot('batch-active');
    $post($priority, $a, ['status' => BufferPost::STATUS_PENDING]);
    $before = count($buffer->lookups);
    verify($console->call('lelang:enforce-social-approval') === 0
        && $priority->fresh()->social_cleanup_status === 'complete'
        && Auction::query()->whereIn('id', $backlog)->where('social_cleanup_status', 'complete')->count() === 9
        && Auction::findOrFail(end($backlog))->social_cleanup_status === 'pending',
        'Periodic verifier did not prioritize the active lot and cap the first batch at ten');
    verify($console->call('lelang:enforce-social-approval') === 0
        && Auction::query()->whereIn('id', $backlog)->where('social_cleanup_status', 'complete')->count() === 10
        && count($buffer->lookups) === $before, 'Subsequent batch did not finish untouched local posts without Buffer lookups');

    app()->forgetInstance(CatalogueModelWrites::class);
    return ['queued_cancelled_and_account_scoped', 'sent_and_no_permission_manual', 'replay_does_not_repeat', 'no_id_requires_manual_review',
        'missing_legacy_id_does_not_block_other_posts', 'transient_failure_retries_and_records_success', 'lost_response_never_repeated_or_claimed',
        'rate_limit_cooldown_applies_to_other_accounts', 'current_approved_fingerprint_kept', 'periodic_verifier_limits_and_prioritizes_batches'];
};
