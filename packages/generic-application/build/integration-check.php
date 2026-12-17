<?php

declare(strict_types=1);

use App\BuildSafe\FixtureAuctionWrites;
use App\Contracts\CatalogueModelWrites;
use App\Models\Auction;
use App\Models\AuctionSyncLog;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as Outbound;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

return static function (Closure $request, string $scratch): array {
    $prefix = '/api/v1/lelang';
    $ingestCredential = bin2hex(random_bytes(18));
    $ciCredential = bin2hex(random_bytes(18));
    $bearer = ['Authorization' => 'Bearer '.$ingestCredential];
    $workflowHeaders = [
        'Authorization' => 'Bearer '.$ciCredential,
        'X-GitHub-Repository' => 'fixture-owner/fixture-project',
        'X-GitHub-Run-ID' => '1',
    ];
    $ciUrl = 'https://ci.fixture.invalid/repos/fixture-owner/fixture-project/actions/runs/1';
    $photo = 'https://file.auction.fixture.invalid/lelang/item/fixture.png';
    $mirrorUrl = 'https://stored.fixture.invalid/fixture-auctions/item/fixture.png';
    $upload = UploadedFile::fake()->image('fixture.png', 16, 16);
    $png = file_get_contents($upload->getRealPath());
    verify(is_string($png) && strlen($png) > 0, 'Could not generate the synthetic auction image');
    $scope = config('lelang');
    $factory = Http::getFacadeRoot();
    $runStatus = 'in_progress';
    $call = static function (string $path, array $body, array $headers, int $status) use ($request, $prefix): array {
        $response = $request($prefix.$path, 'POST', $body, $headers);
        verify($response->getStatusCode() === $status, 'Auction integration '.$path.' returned '.$response->getStatusCode());

        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    };

    verify(! app()->bound(CatalogueModelWrites::class) && Auction::query()->count() === 0
        && AuctionSyncLog::query()->count() === 0, 'Auction fixture is not empty or already has write bindings');
    app()->instance(CatalogueModelWrites::class, new FixtureAuctionWrites);
    config([
        'lelang' => [
            'base_url' => 'https://auction.fixture.invalid', 'photo_base_url' => 'https://file.auction.fixture.invalid',
            'mirror_photos_to_s3' => true, 'mirror_s3_disk' => 'fixture-auctions', 'mirror_s3_prefix' => 'fixture-auctions',
            'mirror_on_sync' => true,
        ],
        'filesystems.disks.fixture-auctions' => [
            'driver' => 'local', 'root' => $scratch.'/storage/auction-media', 'bucket' => 'fixture-only',
            'url' => 'https://stored.fixture.invalid', 'throw' => true,
        ],
    ]);
    $disk = Storage::disk('fixture-auctions');
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(static function (Outbound $outbound) use ($ciUrl, $ciCredential, &$runStatus, $photo, $png) {
        verify($outbound->method() === 'GET', 'Unexpected synthetic HTTP method');
        if ($outbound->url() === $ciUrl) {
            verify($outbound->hasHeader('Authorization', 'Bearer '.$ciCredential), 'Wrong credential passed to fixture CI lookup');

            return Http::response([
                'repository' => ['full_name' => 'fixture-owner/fixture-project'], 'head_branch' => 'fixture-main',
                'path' => '.github/workflows/fixture-ingest.yml', 'event' => 'push', 'status' => $runStatus,
            ]);
        }
        verify($outbound->url() === $photo && ! $outbound->hasHeader('Authorization'), 'Unexpected synthetic media destination or credential');

        return Http::response($png, 200, ['Content-Type' => 'image/png']);
    });
    try {
        $call('/session', [], [], 503);
        config(['lelang.ingest_token' => $ingestCredential]);
        $call('/session', [], [], 401);
        $call('/session', [], ['Authorization' => 'Bearer deliberately-invalid'], 401);
        verify(AuctionSyncLog::query()->count() === 0 && Http::recorded()->isEmpty(),
            'Rejected callers touched the fixture database or made a lookup');

        $session = $call('/session', [], $workflowHeaders, 200)['session_id'];
        $runStatus = 'completed';
        $call('/session', [], $workflowHeaders, 401);
        verify(AuctionSyncLog::query()->count() === 1 && Http::recorded()->count() === 2,
            'Only the active fake workflow should open a session');

        $call('/ingest', ['session_id' => $session, 'items' => []], $bearer, 422);
        verify(Auction::query()->count() === 0 && (int) AuctionSyncLog::findOrFail($session)->pages_fetched === 0,
            'Invalid items changed the fixture inventory');

        $visible = [
            'id' => 'fixture-visible', 'namaLotLelang' => 'Synthetic auction', 'nilaiLimit' => '125000000',
            'tglMulaiLelang' => now()->addDay()->toIso8601String(), 'photos' => [$photo],
        ];
        $past = [
            'id' => 'fixture-past', 'namaLotLelang' => 'Synthetic past auction', 'nilaiLimit' => '100000000',
            'tglMulaiLelang' => now()->subDay()->toIso8601String(), 'photos' => [],
        ];
        $manual = Auction::create([
            'external_id' => 'fixture-manual', 'title' => 'Synthetic manual auction', 'source' => Auction::SOURCE_MANUAL,
            'status' => Auction::STATUS_ACTIVE, 'harga_limit' => 90_000_000, 'tanggal_lelang' => now()->subDay(),
        ]);
        $created = $call('/ingest', ['session_id' => $session, 'items' => [$visible, $past]], $bearer, 200);
        verify($created['created'] === 2 && $created['failed'] === 0
            && $created['seen_external_ids'] === ['fixture-visible', 'fixture-past'],
            'Fixture batch did not create the expected inventory');
        $active = Auction::query()->where('external_id', 'fixture-visible')->sole();
        $key = 'fixture-auctions/item/fixture.png';
        verify($active->photos === [$mirrorUrl] && $disk->get($key) === $png && Http::recorded()->count() === 3,
            'Authenticated ingest did not mirror exact image bytes to local storage');

        // Same ID with an ordinary update; previously mirrored media should be reused.
        $visible['nilaiLimit'] = '140000000';
        $replay = $call('/ingest', ['session_id' => $session, 'items' => [$visible, $past]], $bearer, 200);
        verify($replay['created'] === 0 && $replay['updated'] === 2 && Auction::query()->count() === 3
            && (int) $active->fresh()->harga_limit === 140_000_000 && $active->fresh()->photos === [$mirrorUrl]
            && $disk->allFiles() === [$key] && Http::recorded()->count() === 3,
            'Ingest replay duplicated records or redownloaded previously mirrored media');

        $empty = $call('/finalize', ['session_id' => $session, 'seen_external_ids' => []], $bearer, 200);
        verify($empty['reconciliation_skipped'] === true && Auction::query()->where('status', Auction::STATUS_ACTIVE)->count() === 3,
            'An empty seen list changed active inventory');
        $call('/ingest', ['session_id' => $session, 'items' => [$visible]], $bearer, 422);

        $next = $call('/session', [], $bearer, 200)['session_id'];
        $call('/ingest', ['session_id' => $next, 'items' => [$visible]], $bearer, 200);
        $finalized = $call('/finalize', ['session_id' => $next, 'seen_external_ids' => ['fixture-visible']], $bearer, 200);
        $retry = $call('/finalize', ['session_id' => $next, 'seen_external_ids' => ['fixture-visible']], $bearer, 200);
        verify($finalized['items_ended'] === 1 && $finalized['reconciliation_completed'] === true
            && $retry['already_finalized'] === true && $retry['items_ended'] === 1
            && $manual->fresh()->status === Auction::STATUS_ACTIVE && $active->fresh()->status === Auction::STATUS_ACTIVE
            && Auction::query()->where('external_id', 'fixture-past')->sole()->status === Auction::STATUS_ENDED
            && Http::recorded()->count() === 3, 'Reconciliation did not isolate ended upstream lots');
        $recoverable = Auction::create(['external_id' => 'fixture-photo-recovery', 'title' => 'Synthetic photo recovery',
            'source' => Auction::SOURCE_MANUAL, 'status' => Auction::STATUS_ACTIVE, 'photos' => [],
            'source_payload' => ['photos' => [$photo]]]);
        $job = new \App\Jobs\MirrorAuctionPhotos($recoverable->id);
        app()->call([$job, 'handle']);
        verify($recoverable->fresh()->photos === [$mirrorUrl] && Http::recorded()->count() === 3,
            'The actual retry job did not recover an existing durable mirror without another download');
        app()->call([$job, 'handle']);
        verify(app(\Illuminate\Contracts\Console\Kernel::class)->call('lelang:mirror-photos', ['--auction' => $recoverable->id]) === 0
            && $recoverable->fresh()->photos === [$mirrorUrl] && Http::recorded()->count() === 3
            && $disk->allFiles() === [$key], 'Repeated photo recovery duplicated a URL, object or download');
    } finally {
        Http::swap($factory);
        Storage::forgetDisk('fixture-auctions');
        config(['lelang' => $scope, 'filesystems.disks.fixture-auctions' => null]);
        app()->forgetInstance(CatalogueModelWrites::class);
    }

    return [
        'paths' => ['auth_disabled_and_invalid', 'active_and_completed_fixture_ci', 'invalid_batch_no_write',
            'inventory_and_local_photo_write', 'replay_updates_without_duplicate_or_fetch', 'empty_seen_list_no_reconciliation',
            'closed_session_rejects_ingest', 'finalize_retry_preserves_manual_lots',
            'native_retry_job_recovers_durable_photo_from_payload', 'native_photo_sweep_and_retry_do_not_duplicate_download_or_object'],
        'intercepted_mock_requests' => 3,
    ];
};
