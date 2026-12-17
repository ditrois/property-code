<?php

declare(strict_types=1);

use App\BuildSafe\FixtureAuctionWrites;
use App\BuildSafe\FixtureBufferTransport;
use App\BuildSafe\FixturePostingFailureReporter;
use App\Contracts\CatalogueModelWrites;
use App\Filament\Resources\BufferAccounts\Pages\EditBufferAccount;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\User;
use App\Services\Lelang\AuctionSocialApproval;
use App\Services\Lelang\AuctionTestPosting;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

return static function (Closure $request, Connection $db): array {
    verify(! app()->bound(CatalogueModelWrites::class) && $db->getDriverName() === 'sqlite'
        && $db->getDatabaseName() === ':memory:', 'Manual posting proof requires an isolated write boundary');
    $db->statement('ALTER TABLE buffer_posts ADD COLUMN manual_auction_test_key VARCHAR(64)');
    $db->statement('CREATE UNIQUE INDEX buffer_posts_manual_auction_test_key_unique ON buffer_posts (manual_auction_test_key)');
    app()->instance(CatalogueModelWrites::class, new FixtureAuctionWrites);
    $buffer = new FixtureBufferTransport;
    $reporter = new FixturePostingFailureReporter;
    app()->instance(FixtureBufferTransport::class, $buffer);
    app()->instance(FixturePostingFailureReporter::class, $reporter);
    $approval = app(AuctionSocialApproval::class);
    $admin = User::findOrFail(1);
    $lister = User::findOrFail(2);
    $account = BufferAccount::create([
        'name' => 'Synthetic Buffer Test Auction', 'user_id' => 1, 'access_token' => bin2hex(random_bytes(16)),
        'channel_ids' => ['fixture-instagram', 'fixture-facebook'], 'is_active' => true, 'promote_lelang' => true,
    ]);
    $key = 'fixture-publish/manual-test.mp4';
    Storage::disk('public')->put($key, 'synthetic test render, not a real clip');
    $newLot = static fn (string $scenario): Auction => Auction::create([
        'title' => 'Synthetic Publish Manual '.$scenario, 'external_id' => 'fixture-manual-test-'.$scenario,
        'status' => Auction::STATUS_ACTIVE, 'harga_limit' => 140_000_000, 'social_posting_enabled' => true,
        'batas_akhir_penawaran' => now()->addDays(14), 'photos' => ['property/photos/synthetic-auction-publish.png'],
    ]);
    $approve = static fn (Auction $lot) => $approval->decide($lot->fresh(), $admin, 'approved', $lot->fresh()->socialApprovalFingerprint());
    $revoke = static fn (Auction $lot) => $approval->decide($lot->fresh(), $admin, 'blocked',
        $lot->fresh()->socialApprovalFingerprint(), 'Synthetic revocation');
    $ready = static function (Auction $lot, array $overrides = []) use ($account, $key): BufferAccount {
        $current = $account->fresh();
        $current->update($overrides + [
            'test_auction_id' => $lot->id, 'test_status' => BufferAccount::TEST_STATUS_READY,
            'test_product_kind' => BufferAccount::PRODUCT_LELANG, 'test_video_s3_key' => $key,
            'test_caption' => $lot->title, 'test_error' => null,
            'test_auction_review_fingerprint' => $lot->fresh()->social_review_fingerprint,
            'channel_ids' => ['fixture-instagram', 'fixture-facebook'],
        ]);

        return $current->fresh();
    };
    $page = static fn () => Livewire::actingAs($admin)->test(EditBufferAccount::class, ['record' => $account->id]);
    $ledger = static fn () => BufferPost::query()->where('buffer_account_id', $account->id);

    Auth::guard('web')->setUser($lister);
    verify($request('/dashboard/buffer-accounts/'.$account->id.'/edit')->getStatusCode() === 403,
        'Non-admin reached the manual publication page');
    Livewire::actingAs($admin);
    $edit = $request('/dashboard/buffer-accounts/'.$account->id.'/edit');
    verify($edit->getStatusCode() === 200 && str_contains((string) $edit->getContent(), 'Post Lelang ke Buffer'),
        'The native manual-post action did not render for the synthetic admin');

    $pending = $newLot('no-review');
    $ready($pending);
    $page()->callAction('post_lelang')->assertNotified('Lot tidak boleh diposting');
    verify($account->fresh()->test_status === BufferAccount::TEST_STATUS_FAILED
        && $reporter->recorded === [[FixturePostingFailureReporter::KIND_VIDEO, $account->id]]
        && $buffer->serviceLookups === [] && $buffer->submissions === [] && $ledger()->count() === 0,
        'A lot without approval reached the fake transport or was not visibly rejected');

    $gated = $newLot('wrong-test-slot');
    $approve($gated);
    $ready($gated, ['test_product_kind' => BufferAccount::PRODUCT_JASA_DRONE]);
    $page()->callAction('post_lelang')->assertNotified('Media belum siap');
    verify($account->fresh()->test_product_kind === BufferAccount::PRODUCT_JASA_DRONE, 'Wrong-content slot was changed');
    $ready($gated, ['test_video_s3_key' => null]);
    $page()->callAction('post_lelang')->assertNotified('Video belum siap');
    $ready($gated, ['channel_ids' => []]);
    $page()->callAction('post_lelang')->assertNotified('Belum ada channel dipilih');
    verify($buffer->serviceLookups === [] && $buffer->submissions === [] && $ledger()->count() === 0,
        'An incomplete or wrong-content test slot reached the fake sender');

    $stale = $newLot('stale-version');
    $approve($stale);
    $old = $ready($stale)->test_auction_review_fingerprint;
    $db->table('auctions')->where('id', $stale->id)->update(['harga_limit' => 152_000_000]);
    $approve($stale);
    $page()->callAction('post_lelang')->assertNotified('Post ke Buffer gagal');
    verify($stale->fresh()->canBePostedToSocialMedia() && $stale->fresh()->social_review_fingerprint !== $old
        && $account->fresh()->test_auction_review_fingerprint === $old && $buffer->submissions === [] && $ledger()->count() === 0,
        'A valid new version incorrectly authorized the older manual render');

    $late = $newLot('late-revocation');
    $approve($late);
    $ready($late);
    $buffer->beforeChannelServices = static fn () => $revoke($late);
    $page()->callAction('post_lelang')->assertNotified('Post ke Buffer gagal');
    verify(! $late->fresh()->canBePostedToSocialMedia() && $buffer->submissions === [] && $ledger()->count() === 0,
        'The last send boundary allowed a manual test whose approval was just revoked');

    $current = $newLot('approved');
    $approve($current);
    $ready($current);
    $lockName = 'auction-social-approval:'.$current->id;
    $duringLock = static function () use ($lockName): void {
        $otherOwner = Cache::lock($lockName, 1);
        $taken = $otherOwner->get();
        if ($taken) {
            $otherOwner->release();
        }
        verify(! $taken, 'The approval lock was not held during manual submission or ledger creation');
    };
    $buffer->duringSubmission = $duringLock;
    $ledgerSaves = 0;
    BufferPost::created(static function (BufferPost $post) use ($current, $account, $duringLock, &$ledgerSaves): void {
        if ($post->auction_id === $current->id && $post->buffer_account_id === $account->id) {
            $duringLock();
            $ledgerSaves++;
        }
    });
    $page()->callAction('post_lelang')->assertNotified('Posted ke Buffer');
    $row = $ledger()->where('auction_id', $current->id)->sole();
    verify($buffer->submissions[0]['account'] === $account->id
        && array_column($buffer->submissions[0]['posts'], 'channelId') === ['fixture-instagram', 'fixture-facebook']
        && $row->status === BufferPost::STATUS_POSTED && $row->other_product_kind === BufferAccount::PRODUCT_LELANG
        && $row->auction_review_fingerprint === $current->fresh()->social_review_fingerprint && count($row->channel_results) === 2
        && $row->property_id === null && $ledgerSaves === 1 && $account->fresh()->test_status === BufferAccount::TEST_STATUS_IDLE,
        'Approved manual action did not submit once, keep test-post history, and clear its ready state');
    $released = Cache::lock($lockName, 1);
    verify($released->get(), 'Approval lock was not released after the manual send');
    $released->release();
    $buffer->duringSubmission = null;
    $page()->callAction('post_lelang')->assertNotified('Media belum siap');
    verify(count($buffer->submissions) === 1 && $ledger()->count() === 1, 'A completed ready slot was replayed');

    // Retry only the explicitly rejected destination; preserve the first ID.
    $partial = $newLot('partial-send');
    $approve($partial);
    $ready($partial);
    $buffer->failChannelsOnce = ['fixture-facebook'];
    $page()->callAction('post_lelang')->assertNotified('Sebagian channel berhasil');
    $readyAfterPartial = $account->fresh()->test_status;
    $firstPartial = $ledger()->where('auction_id', $partial->id)->oldest('id')->firstOrFail();
    $accepted = collect($firstPartial->channel_results)->whereNotNull('postId')->pluck('channelId')->all();
    $page()->callAction('post_lelang')->assertNotified('Posted ke Buffer');
    $retried = array_column($buffer->submissions[2]['posts'] ?? [], 'channelId');
    $completed = $ledger()->where('auction_id', $partial->id)->sole();
    verify($readyAfterPartial === BufferAccount::TEST_STATUS_READY && $accepted === ['fixture-instagram']
        && $retried === ['fixture-facebook'] && $completed->id === $firstPartial->id
        && $completed->channel_results[0]['postId'] === $firstPartial->channel_results[0]['postId']
        && collect($completed->channel_results)->pluck('submissionState')->all() === ['posted', 'posted'],
        'Retry replayed a successful destination or duplicated/replaced its history');

    $lost = $newLot('lost-response');
    $approve($lost);
    $ready($lost);
    $blocked = false;
    $buffer->duringSubmission = static function () use ($account, &$blocked): void {
        try {
            app(AuctionTestPosting::class)->send($account->fresh(), []);
        } catch (DomainException $error) {
            $blocked = str_contains($error->getMessage(), 'masih diproses');
        }
    };
    $buffer->loseNextSubmissionResponse = true;
    $page()->callAction('post_lelang')->assertNotified('Hasil posting belum pasti');
    $buffer->duringSubmission = null;
    $page()->callAction('post_lelang')->assertNotified('Hasil posting belum pasti');
    verify($blocked && count($buffer->submissions) === 4
        && collect($ledger()->where('auction_id', $lost->id)->sole()->channel_results)->pluck('submissionState')->all() === ['unknown', 'unknown'],
        'Competing click or retry after a lost acknowledgement submitted again');
    app()->forgetInstance(CatalogueModelWrites::class);

    return [
        'checks' => ['non_admin_cannot_open_test_page', 'unapproved_rejected_before_transport', 'wrong_content_no_video_and_no_channels_refused',
            'reapproved_new_material_rejects_stale_clip', 'late_revocation_stops_final_manual_send',
            'approved_fixture_sends_one_batch_with_lock_held', 'test_send_counts_in_auction_ledger',
            'full_success_clears_test_slot_and_no_replay', 'partial_retry_sends_only_rejected_channel',
            'concurrent_send_is_blocked', 'lost_response_is_not_retried'],
        'observation' => ['status_after_partial' => $readyAfterPartial,
            'successful_channels_requested_again' => array_values(array_intersect($accepted, $retried)),
            'retry_channels' => $retried],
    ];
};
