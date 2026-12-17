<?php

declare(strict_types=1);

use App\BuildSafe\FixtureAuctionVideoBuilder;
use App\BuildSafe\FixtureAuctionWrites;
use App\BuildSafe\FixtureBufferTransport;
use App\Contracts\CatalogueModelWrites;
use App\Jobs\PostPropertyToBuffer;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\BufferPostSlot;
use App\Models\User;
use App\Services\Lelang\AuctionSocialApproval;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

return static function (Connection $db): array {
    verify(! app()->bound(CatalogueModelWrites::class) && $db->getDriverName() === 'sqlite'
        && $db->getDatabaseName() === ':memory:', 'Publish proof requires a clean in-memory write boundary');
    app()->instance(CatalogueModelWrites::class, new FixtureAuctionWrites);
    $client = new FixtureBufferTransport;
    $render = new FixtureAuctionVideoBuilder;
    app()->instance(FixtureBufferTransport::class, $client);
    app()->instance(FixtureAuctionVideoBuilder::class, $render);
    $approval = app(AuctionSocialApproval::class);
    $admin = User::findOrFail(1);
    $account = BufferAccount::create([
        'name' => 'Synthetic Buffer Publish', 'user_id' => 1, 'access_token' => bin2hex(random_bytes(14)),
        'channel_ids' => ['fixture-instagram', 'fixture-facebook'], 'is_active' => true, 'promote_lelang' => true,
    ]);
    $photoKey = 'property/photos/synthetic-auction-publish.png';
    $file = UploadedFile::fake()->image('fixture-auction.png', 25, 25);
    Storage::disk('public')->put($photoKey, file_get_contents($file->getRealPath()));

    $lot = static fn (string $scenario, int $days = 14): Auction => Auction::create([
        'title' => 'Synthetic Publish '.$scenario, 'external_id' => 'fixture-publish-'.$scenario,
        'status' => Auction::STATUS_ACTIVE, 'harga_limit' => 130_000_000, 'social_posting_enabled' => true,
        'batas_akhir_penawaran' => now()->addDays($days), 'photos' => [$photoKey],
    ]);
    $slot = static fn (?BufferPost $existing = null): BufferPostSlot => BufferPostSlot::create([
        'buffer_account_id' => $account->id, 'scheduled_at' => now(), 'claimed_at' => now(),
        'buffer_post_id' => $existing?->id,
    ]);
    $deliver = static function (BufferPostSlot $slot): BufferPost {
        app()->call([new PostPropertyToBuffer($slot->id), 'handle']);

        return $slot->fresh()->bufferPost()->sole();
    };
    $approve = static fn (Auction $lot) => $approval->decide($lot->fresh(), $admin, 'approved', $lot->fresh()->socialApprovalFingerprint());
    $block = static fn (Auction $lot) => $approval->decide($lot->fresh(), $admin, 'blocked',
        $lot->fresh()->socialApprovalFingerprint(), 'Synthetic removal');
    $hold = static fn (BufferPost $post): bool => $post->status === BufferPost::STATUS_HELD
        && $post->processing_stage === 'approval_hold';

    $unapproved = $lot('no-approval');
    $post = $deliver($slot());
    verify(! $unapproved->fresh()->hasSocialApproval() && $hold($post) && $post->auction_id === null
        && $render->renders === [] && $client->serviceLookups === [] && $client->submissions === [],
        'An unapproved lot reached rendering or the fake sender');

    $nearDeadline = $lot('near-deadline', 3);
    $approve($nearDeadline);
    $post = $deliver($slot());
    verify($nearDeadline->fresh()->hasSocialApproval() && $hold($post) && $post->auction_id === null
        && $render->renders === [] && $client->submissions === [], 'A lot inside the minimum bidding window reached rendering');

    $duringRender = $lot('revoked-during-render');
    $approve($duringRender);
    $render->onRender = static fn () => $block($duringRender);
    $post = $deliver($slot());
    verify($post->auction_id === $duringRender->id && $hold($post) && count($render->renders) === 1
        && $client->serviceLookups === [] && $client->submissions === [], 'Revocation during render failed to prevent submission');

    $newVersion = $lot('new-approval-after-render');
    $approve($newVersion);
    $oldFingerprint = $newVersion->fresh()->social_review_fingerprint;
    $render->onRender = static function () use ($db, $approve, $newVersion): void {
        // A normal upstream change and subsequent admin approval of the new version.
        $db->table('auctions')->where('id', $newVersion->id)->update(['harga_limit' => 145_000_000]);
        $approve($newVersion);
    };
    $post = $deliver($slot());
    verify($hold($post) && $post->auction_id === $newVersion->id && $post->auction_review_fingerprint === $oldFingerprint
        && $newVersion->fresh()->canBePostedToSocialMedia() && $newVersion->fresh()->social_review_fingerprint !== $oldFingerprint
        && count($client->serviceLookups) === 1 && $client->submissions === [], 'Old rendered media passed under a new approval');

    // Exclude the prior scenario from this account's next fixture selection.
    $block($newVersion);
    $beforeSend = $lot('revoked-during-channel-lookup');
    $approve($beforeSend);
    $client->beforeChannelServices = static fn () => $block($beforeSend);
    $post = $deliver($slot());
    verify($hold($post) && $post->auction_id === $beforeSend->id && count($client->serviceLookups) === 2
        && $client->submissions === [], 'Revocation after channel lookup began crossed the final approval lock');

    $retryLot = $lot('stale-partial-submit');
    $approve($retryLot);
    $partial = BufferPost::create([
        'buffer_account_id' => $account->id, 'auction_id' => $retryLot->id, 'status' => BufferPost::STATUS_PENDING,
        'processing_stage' => 'buffer_api', 'auction_review_fingerprint' => $retryLot->fresh()->social_review_fingerprint,
        'channel_results' => [['channelId' => 'fixture-instagram', 'postId' => 'fixture-previous-version-id', 'error' => null]],
    ]);
    $snapshot = $partial->channel_results;
    $db->table('auctions')->where('id', $retryLot->id)->update(['harga_limit' => 155_000_000]);
    $approve($retryLot);
    $before = count($render->renders);
    $post = $deliver($slot($partial));
    verify($hold($post) && $post->id === $partial->id && $post->auction_id === $retryLot->id
        && $post->channel_results === $snapshot && count($render->renders) === $before && $client->submissions === [],
        'Retry got relabeled or lost its original remote result after approval changed');
    $block($retryLot);

    $approved = $lot('current-approval');
    $approve($approved);
    $lockName = 'auction-social-approval:'.$approved->id;
    $assertLocked = static function () use ($lockName): void {
        $competing = Cache::lock($lockName, 1);
        $acquired = $competing->get();
        if ($acquired) {
            $competing->release();
        }
        verify(! $acquired, 'Another approval writer could take the lock during submit or ledger save');
    };
    $client->duringSubmission = $assertLocked;
    $ledgerUnderLock = 0;
    BufferPost::saved(static function (BufferPost $post) use ($approved, $assertLocked, &$ledgerUnderLock): void {
        if ($post->auction_id === $approved->id && $post->wasChanged('channel_results') && ! empty($post->channel_results[0]['postId'])) {
            $assertLocked();
            $ledgerUnderLock++;
        }
    });
    $liveSlot = $slot();
    $sent = $deliver($liveSlot);
    $calls = $client->submissions;
    verify(count($calls) === 1 && $calls[0]['account'] === $account->id
        && array_column($calls[0]['posts'], 'channelId') === $account->getSelectedChannelIds()
        && $sent->status === BufferPost::STATUS_POSTED && $sent->processing_stage === 'completed'
        && count($sent->channel_results) === 2 && $sent->buffer_update_id === 'fixture-post-1-0'
        && $sent->auction_review_fingerprint === $approved->fresh()->social_review_fingerprint && $ledgerUnderLock === 1,
        'Valid approval did not send exactly one fixture batch and persist both results under lock');
    $released = Cache::lock($lockName, 1);
    verify($released->get(), 'The approval lock was not released after the worker');
    $released->release();
    verify($deliver($liveSlot)->getRawOriginal() === $sent->getRawOriginal() && $client->submissions === $calls,
        'Replay of a completed slot resent the batch or changed the ledger');
    app()->forgetInstance(CatalogueModelWrites::class);

    return ['unapproved_and_near_deadline_blocked_before_render', 'revoked_during_render_blocked',
        'reapproval_of_changed_material_never_sends_old_video', 'late_revocation_blocked_at_final_boundary',
        'stale_retry_preserves_original_result_without_resend', 'only_current_approval_sends_one_batch',
        'submit_and_result_saved_under_same_lock', 'completed_slot_replay_does_not_resend'];
};
