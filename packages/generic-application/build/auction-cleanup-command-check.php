<?php

use App\BuildSafe\FixtureAuctionWrites;
use App\BuildSafe\FixtureBufferTransport;
use App\Contracts\CatalogueModelWrites;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Http;

return static function (Connection $db): array {
    verify($db->getDatabaseName() === ':memory:' && ! app()->bound(CatalogueModelWrites::class),
        'Auction cleanup proof must be isolated from operating writers');
    $oldDeadlines = $db->table('auctions')->pluck('batas_akhir_penawaran', 'id');
    $db->table('auctions')->update(['batas_akhir_penawaran' => null]);
    app()->instance(CatalogueModelWrites::class, new FixtureAuctionWrites);
    $previousTransport = app(FixtureBufferTransport::class);
    $buffer = new FixtureBufferTransport;
    app()->instance(FixtureBufferTransport::class, $buffer);
    $account = BufferAccount::create(['name' => 'Synthetic Buffer Deadline Cleanup', 'user_id' => 1,
        'access_token' => 'synthetic-token', 'channel_ids' => ['fixture-cleanup-channel'], 'is_active' => false]);
    $create = static function (string $kind) use ($account): array {
        $lot = Auction::create(['external_id' => 'fixture-cleanup-'.$kind, 'title' => 'Synthetic cleanup '.$kind,
            'source' => Auction::SOURCE_MANUAL, 'status' => Auction::STATUS_ACTIVE,
            'social_posting_enabled' => true, 'batas_akhir_penawaran' => now()->subDays(3)]);
        $id = 'fixture-cleanup-'.$kind;
        $post = BufferPost::create(['buffer_account_id' => $account->id, 'auction_id' => $lot->id,
            'status' => BufferPost::STATUS_POSTED, 'channel_results' => [
                ['channelId' => 'fixture-cleanup-channel', 'postId' => $id, 'error' => null],
            ]]);

        return [$lot, $post, $id];
    };
    $kernel = app(Kernel::class);
    try {
        [$pendingLot, $pending, $pendingId] = $create('pending');
        $buffer->remote[$account->id][$pendingId] = ['id' => $pendingId, 'status' => 'pending', 'allowedActions' => ['deletePost']];
        $before = $pending->fresh()->getRawOriginal();
        verify($kernel->call('lelang:cleanup-social-posts', ['--dry-run' => true]) === 0
            && $pending->fresh()->getRawOriginal() === $before && $pendingLot->fresh()->social_posting_enabled
            && $buffer->deleteAttempts === [], 'A cleanup dry-run changed its rows or deleted a remote object');
        verify($kernel->call('lelang:cleanup-social-posts') === 0
            && $pending->fresh()->status === BufferPost::STATUS_DELETED
            && ! $pendingLot->fresh()->social_posting_enabled
            && $buffer->deleted === [[$account->id, $pendingId]], 'The tracked queued fixture was not cancelled once');
        verify($kernel->call('lelang:cleanup-social-posts') === 0 && count($buffer->deleteAttempts) === 1,
            'A repeated cleanup cancelled the same post again');
        [$sentLot, $sent, $sentId] = $create('sent');
        $buffer->remote[$account->id][$sentId] = ['id' => $sentId, 'status' => 'sent', 'allowedActions' => []];
        verify($kernel->call('lelang:cleanup-social-posts') === 1
            && isset($sent->fresh()->channel_results[0]['nativeCleanupRequiredAt'])
            && isset($buffer->remote[$account->id][$sentId]) && count($buffer->deleteAttempts) === 1,
            'An already-published fixture was deleted instead of flagged for native cleanup');
        [$unknownLot, $unknown, $unknownId] = $create('unknown');
        verify($kernel->call('lelang:cleanup-social-posts') === 1
            && isset($unknown->fresh()->channel_results[0]['deleteError'])
            && $unknown->fresh()->status !== BufferPost::STATUS_DELETED && count($buffer->deleteAttempts) === 1,
            'An uncertain lookup was treated as successful deletion');
        verify(Http::recorded()->isEmpty(), 'The cleanup proof attempted external HTTP');
    } finally {
        foreach ($oldDeadlines as $id => $value) {
            $db->table('auctions')->where('id', $id)->update(['batas_akhir_penawaran' => $value]);
        }
        app()->forgetInstance(CatalogueModelWrites::class);
        app()->instance(FixtureBufferTransport::class, $previousTransport);
    }
    return ['checks' => ['dry_run_changes_no_rows_or_remote_objects', 'queued_post_cancelled_once',
        'repeat_cleanup_does_not_replay_deletion', 'published_post_requires_native_cleanup',
        'uncertain_lookup_never_claims_successful_deletion'], 'external_requests' => 0,
        'real_remote_deletions' => 0, 'only_simulated_buffer_objects' => true];
};
