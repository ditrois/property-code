<?php

use App\Jobs\PostPropertyToBuffer;
use App\Contracts\CatalogueModelWrites;
use App\BuildSafe\FixtureAuctionWrites;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use App\Models\BufferPostSlot;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

return static function (Connection $db): array {
    verify($db->getDatabaseName() === ':memory:' && config('filesystems.disks.public.driver') === 'local',
        'Lifecycle checks require an invented in-memory database and local files');
    verify(! app()->bound(CatalogueModelWrites::class), 'Unexpected operating write adapter in the synthetic lifecycle check');
    app()->instance(CatalogueModelWrites::class, new FixtureAuctionWrites);
    $kernel = app(Kernel::class);
    $oldTime = Carbon::getTestNow();
    $oldImmutableTime = CarbonImmutable::getTestNow();
    $oldTimezone = config('app.timezone');
    $oldPhpTimezone = date_default_timezone_get();
    $active = BufferAccount::where('is_active', true)->pluck('id')->all();
    Bus::fake();
    BufferAccount::query()->update(['is_active' => false]);
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-18T03:00:00Z'));
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-18T03:00:00Z'));
    config(['app.timezone' => 'Asia/Makassar']);
    date_default_timezone_set('Asia/Makassar');
    try {
        $account = BufferAccount::create(['user_id' => 1, 'name' => 'Synthetic Buffer Scheduler Lifecycle',
            'access_token' => 'synthetic-token', 'is_active' => true, 'posts_per_day' => 2,
            'channel_ids' => ['fixture-channel'], 'promote_lelang' => false, 'promote_loker_gianyar' => false]);
        verify($kernel->call('buffer:generate-slots', ['--date' => '2026-12-18']) === 0, 'Slot generation failed');
        $slots = BufferPostSlot::where('buffer_account_id', $account->id)->get();
        verify($slots->count() === 2 && BufferPost::where('buffer_account_id', $account->id)->count() === 2,
            'The day plan did not create two paired post/slot records');
        foreach ($slots as $slot) {
            $local = $slot->scheduled_at->copy()->timezone('Asia/Makassar');
            verify($local->hour >= 7 && $local->hour < 22 && $local->minute % 5 === 0,
                'Slot time is outside the WITA window or five-minute grid');
        }
        verify($kernel->call('buffer:generate-slots', ['--date' => '2026-12-18']) === 0
            && BufferPostSlot::where('buffer_account_id', $account->id)->count() === 2,
            'Replanning the same date duplicated slots');
        BufferPostSlot::where('buffer_account_id', $account->id)->update(['scheduled_at' => now()]);
        verify($kernel->call('buffer:auto-post') === 0 && $kernel->call('buffer:auto-post') === 0,
            'The synthetic claim command failed');
        Bus::assertDispatchedTimes(PostPropertyToBuffer::class, 2);
        verify(BufferPostSlot::where('buffer_account_id', $account->id)->whereNull('claimed_at')->count() === 0,
            'A claimed slot was left available for replay');
        $past = Auction::create(['external_id' => 'fixture-lifecycle-expired', 'title' => 'Synthetic expired lifecycle auction', 'source' => Auction::SOURCE_MANUAL,
            'status' => Auction::STATUS_ACTIVE, 'batas_akhir_penawaran' => now()->subMinute()]);
        $undated = Auction::create(['external_id' => 'fixture-lifecycle-undated', 'title' => 'Synthetic undated lifecycle auction', 'source' => Auction::SOURCE_MANUAL,
            'status' => Auction::STATUS_ACTIVE, 'batas_akhir_penawaran' => null]);
        verify($kernel->call('lelang:expire-passed') === 0 && $past->fresh()->status === Auction::STATUS_ENDED
            && $undated->fresh()->status === Auction::STATUS_ACTIVE, 'Expiration changed an undated lot or missed its actual deadline');
        $disk = Storage::disk('fixture-private');
        $oldExport = 'exports/rumah123/fixture-expired.zip';
        $original = 'property/shm/synthetic-never-delete.jpg';
        $disk->put($oldExport, 'Synthetic expired ZIP');
        $disk->put($original, 'Synthetic original evidence');
        touch($disk->path($oldExport), now()->subDays(15)->timestamp);
        verify($kernel->call('rumah123:cleanup-exports', ['--dry-run' => true]) === 0 && $disk->exists($oldExport),
            'Dry-run removed a synthetic export');
        verify($kernel->call('rumah123:cleanup-exports') === 0 && ! $disk->exists($oldExport)
            && $disk->get($original) === 'Synthetic original evidence', 'Export cleanup touched an original file');
        $media = Storage::disk('public');
        $media->put('property/photos/synthetic-original.jpg', 'Synthetic original photo');
        $media->put('buffer/video/synthetic-untracked.mp4', 'Synthetic untracked render');
        verify($kernel->call('buffer:cleanup-old-videos', ['--dry-run' => true]) === 0
            && $media->get('property/photos/synthetic-original.jpg') === 'Synthetic original photo'
            && $media->get('buffer/video/synthetic-untracked.mp4') === 'Synthetic untracked render',
            'Render retention dry-run did not protect original and uncertain media');
        verify(Http::recorded()->isEmpty(), 'A lifecycle check attempted external HTTP');
    } finally {
        BufferAccount::query()->update(['is_active' => false]);
        BufferAccount::whereIn('id', $active)->update(['is_active' => true]);
        Carbon::setTestNow($oldTime);
        CarbonImmutable::setTestNow($oldImmutableTime);
        config(['app.timezone' => $oldTimezone]);
        date_default_timezone_set($oldPhpTimezone);
        app()->forgetInstance(CatalogueModelWrites::class);
    }
    return ['checks' => ['wita_slot_window_and_grid', 'paired_post_and_slot_creation', 'same_day_plan_no_duplicates',
        'repeated_claim_dispatches_each_slot_once', 'auction_deadline_and_undated_guard',
        'expired_export_dry_run_does_not_delete', 'export_cleanup_preserves_private_originals',
        'render_retention_preserves_original_and_untracked_media'], 'external_requests' => 0,
        'real_post_jobs_executed' => 0, 'only_synthetic_rows_and_local_files' => true];
};
