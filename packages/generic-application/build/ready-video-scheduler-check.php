<?php

declare(strict_types=1);

use App\BuildSafe\FixtureBufferTransport;
use App\Jobs\SendReadyVideo;
use App\Models\BufferAccount;
use App\Models\ReadyVideoCampaign;
use App\Services\ReadyVideos\VideoCampaigns;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;

return static function (Connection $db): array {
    verify(app()->environment('testing') && $db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:',
        'Ready Video requires isolated testing SQLite');
    $clock = date_default_timezone_get();
    $dispatcher = Bus::getFacadeRoot();
    $transport = app(FixtureBufferTransport::class);
    $buffer = new FixtureBufferTransport;
    app()->instance(FixtureBufferTransport::class, $buffer);
    Bus::fake([SendReadyVideo::class]);
    date_default_timezone_set('Asia/Makassar');
    Date::setTestNow(CarbonImmutable::parse('2026-12-16 09:00:00', 'Asia/Makassar'));
    try {
        $account = BufferAccount::create([
            'name' => 'Synthetic Buffer Ready Video', 'user_id' => 1, 'access_token' => bin2hex(random_bytes(16)),
            'channel_ids' => ['fixture-ready-fb', 'fixture-ready-ig'], 'is_active' => true, 'posts_per_day' => 1,
        ]);
        $campaigns = app(VideoCampaigns::class);
        $tick = static fn (): int => app(Kernel::class)->call('buffer:ready-videos');
        $send = static fn (int $id) => app()->call([new SendReadyVideo($id), 'handle']);
        $make = static function (string $scenario, array $channels, array $propertyIds = [], array $overrides = []) use ($db, $account): ReadyVideoCampaign {
            $key = 'ready-videos/originals/synthetic-'.$scenario.'.mp4';
            Storage::disk('public')->put($key, 'Synthetic clip '.$scenario);
            // The delivery rehearsal starts after upload validation; no ffprobe is run.
            $id = $db->table('ready_videos')->insertGetId([
                'title' => 'Synthetic Ready Video '.$scenario, 'scope' => $propertyIds === [] ? 'global' : 'single',
                'storage_key' => $key, 'status' => 'ready', 'sha256' => hash('sha256', 'Synthetic clip '.$scenario),
                'property_ids' => json_encode($propertyIds, JSON_THROW_ON_ERROR),
                'media_info' => '{"duration":40,"width":1080,"height":1920}',
            ]);

            return ReadyVideoCampaign::create($overrides + [
                'ready_video_id' => $id, 'title' => 'Synthetic Ready Video '.$scenario,
                'caption' => 'Synthetic Ready Video '.$scenario,
                'targets' => array_map(fn ($channel) => ['channel_id' => $channel, 'buffer_account_id' => $account->id], $channels),
                'starts_at' => now()->addMinutes(2), 'expires_at' => now()->addHour(),
                'recurrence' => 'once', 'interval_days' => 1, 'month_end' => 'skip',
            ]);
        };

        $main = $make('two-destinations', ['fixture-ready-fb', 'fixture-ready-ig']);
        verify($tick() === 0 && $main->deliveries()->count() === 0, 'A draft queued delivery');
        $campaigns->activate($main);
        verify($main->fresh()->next_due_at->format('Y-m-d H:i P') === '2026-12-16 09:02 +08:00'
            && $tick() === 0 && $main->deliveries()->count() === 0, 'Activation sent before its WITA slot');
        Date::setTestNow($main->fresh()->next_due_at);
        verify($tick() === 0 && $tick() === 0 && $main->deliveries()->count() === 2
            && $main->deliveries()->where('status', 'scheduled')->count() === 2, 'Repeated tick duplicated or dropped delivery rows');
        Bus::assertDispatchedTimes(SendReadyVideo::class, 2);
        $fb = $main->deliveries()->where('channel_id', 'fixture-ready-fb')->sole();
        $ig = $main->deliveries()->where('channel_id', 'fixture-ready-ig')->sole();
        $send($fb->id);
        $send($fb->id);
        $buffer->loseNextReadyVideoResponse = true;
        $send($ig->id);
        $send($ig->id);
        verify($fb->fresh()->status === 'accepted' && $ig->fresh()->status === 'uncertain'
            && $ig->fresh()->buffer_post_id === null && array_column($buffer->readyVideoWrites, 'channel') === ['fixture-ready-fb', 'fixture-ready-ig'],
            'One occurrence did not reserve once per account, or an accepted/unknown delivery was replayed');

        $postId = $fb->fresh()->buffer_post_id;
        $buffer->remote[$account->id][$postId] = ['id' => $postId, 'channelId' => 'fixture-ready-ig', 'status' => 'sent'];
        verify($tick() === 0 && $fb->fresh()->status === 'uncertain' && $fb->fresh()->published_at === null,
            'A different channel was incorrectly treated as publication');
        Date::setTestNow(now()->addMinutes(16));
        $buffer->remote[$account->id][$postId] = ['id' => $postId, 'channelId' => 'fixture-ready-fb',
            'status' => 'sent', 'externalLink' => 'https://social.example.invalid/fixture-ready'];
        verify($tick() === 0 && $fb->fresh()->status === 'published'
            && $fb->fresh()->external_url === 'https://social.example.invalid/fixture-ready'
            && $ig->fresh()->status === 'uncertain'
            && $buffer->lookups === [[$account->id, [$postId]], [$account->id, [$postId]]],
            'Readback did not resolve only the known, channel-matched post ID');

        $next = $make('blocked-follow-up', ['fixture-ready-ig']);
        $campaigns->activate($next);
        Date::setTestNow($next->fresh()->next_due_at);
        $tick();
        $nextDelivery = $next->deliveries()->sole();
        $send($nextDelivery->id);
        verify($nextDelivery->fresh()->status === 'held' && str_contains($nextDelivery->fresh()->reason, 'sebelumnya belum pasti')
            && count($buffer->readyVideoWrites) === 2, 'The next campaign sent to a channel with an unresolved prior attempt');

        $missed = $make('missed', ['fixture-ready-fb']);
        $campaigns->activate($missed);
        Date::setTestNow($missed->fresh()->next_due_at->addMinutes(6));
        verify($tick() === 0 && $missed->deliveries()->sole()->status === 'missed', 'A missed delivery entered the replay queue');
        Bus::assertDispatchedTimes(SendReadyVideo::class, 3);

        $expiry = $make('expires', ['fixture-ready-fb'], overrides: ['expires_at' => now()->addMinutes(3)]);
        $campaigns->activate($expiry);
        Date::setTestNow($expiry->fresh()->expires_at);
        verify($tick() === 0 && $expiry->fresh()->status === 'expired' && $expiry->deliveries()->count() === 0,
            'An expired campaign queued a delivery');

        $propertyId = $db->table('properties')->insertGetId([
            'title' => 'Synthetic Ready Video Listing', 'slug' => 'synthetic-ready-video-listing', 'status' => 'Published', 'type' => 'Tanah',
        ]);
        $listing = $make('sold-before-tick', ['fixture-ready-fb'], [$propertyId]);
        $campaigns->activate($listing);
        $db->table('properties')->where('id', $propertyId)->update(['status' => 'Sold']);
        Date::setTestNow($listing->fresh()->next_due_at);
        verify($tick() === 0 && $listing->fresh()->status === 'expired' && $listing->deliveries()->count() === 0,
            'A sold listing remained eligible at the scheduled recheck');

        // Simulate a dead worker after recording the pre-send checkpoint.
        $nextDelivery->update(['status' => 'submitting', 'started_at' => now()->subMinutes(20)]);
        verify($tick() === 0 && $nextDelivery->fresh()->status === 'uncertain', 'A stale submission was not held for review');
        $send($nextDelivery->id);
        Bus::assertDispatchedTimes(SendReadyVideo::class, 3);
        verify(count($buffer->readyVideoWrites) === 2, 'Reconciliation or stale-worker recovery sent another post');

        return [
            'checks' => [
                'draft_and_pre_due_no_dispatch', 'wita_schedule', 'repeated_tick_no_duplicate',
                'multi_channel_reserves_once_and_accepted_no_replay', 'lost_ack_no_replay',
                'readback_rejects_wrong_channel_and_confirms_matching_known_id', 'unresolved_channel_blocks_followup',
                'missed_slot_no_replay', 'expired_campaign_no_dispatch', 'sold_property_no_dispatch',
                'interrupted_submission_held',
            ],
            'synthetic_deliveries' => count($buffer->readyVideoWrites),
            'live_transport_enabled' => false,
        ];
    } finally {
        Date::setTestNow();
        date_default_timezone_set($clock);
        Bus::swap($dispatcher);
        app()->instance(FixtureBufferTransport::class, $transport);
    }
};
