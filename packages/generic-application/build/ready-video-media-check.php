<?php

declare(strict_types=1);

use App\Filament\Resources\ReadyVideos\Pages\CreateReadyVideo;
use App\Filament\Resources\ReadyVideos\Pages\EditReadyVideo;
use App\Filament\Resources\ReadyVideos\ReadyVideoResource;
use App\Jobs\InspectReadyVideo;
use App\Jobs\SendReadyVideo;
use App\Models\ReadyVideo;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function verifyMedia(bool $condition, string $reason): void
{
    if (! $condition) {
        fwrite(STDERR, $reason.PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__);
[$script, $scratch, $public, $fixtures, $probe] = $argv + array_fill(0, 5, '');
verifyMedia($scratch !== '' && $public !== '' && realpath($fixtures) === $fixtures
    && realpath($probe) === $probe && basename($probe) === 'ffprobe' && is_executable($probe), 'Expected isolated fixtures and explicitly configured local ffprobe');
$paths = [
    'valid' => $fixtures.'/synthetic-valid.mp4',
    'unsupported' => $fixtures.'/synthetic-unsupported.mp4',
];
foreach ($paths as $path) {
    verifyMedia(is_file($path) && ! is_link($path) && filesize($path) > 0 && filesize($path) < 500_000, 'Fixture was missing or too large');
}

require $root.'/vendor/autoload.php';
$app = (require __DIR__.'/boot.php')($scratch, $public);
$db = $app['db']->connection();
verifyMedia($app->environment('testing') && $db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:',
    'Refusing to touch non-fixture data');
verifyMedia(config('filesystems.disks.public.driver') === 'local'
    && config('filesystems.disks.public.root') === $scratch.'/storage/media', 'Refusing to use non-fixture media storage');
$db->unprepared(file_get_contents($root.'/build/schema-only.sql'));
$app->instance('request', Request::create('http://localhost/'));
$httpRedirector = $app->make('redirect');
$db->table('users')->insert([
    ['id' => 1, 'name' => 'Synthetic Admin', 'email' => 'admin@example.invalid', 'role' => 'Admin', 'password' => Hash::make('fixture-only-password')],
    ['id' => 2, 'name' => 'Synthetic Staff', 'email' => 'staff@example.invalid', 'role' => 'Property Lister', 'password' => Hash::make('fixture-only-password')],
]);
config(['services.ffmpeg.ffprobe_path' => $probe]);
Http::preventStrayRequests();
Http::fake(static function (): never {
    verifyMedia(false, 'Unexpected HTTP attempt from media app');
    exit(1);
});
Process::preventStrayProcesses();
Process::fake(static function (): never {
    verifyMedia(false, 'Unexpected facade process invocation; only pinned native ffprobe is allowed');
    exit(1);
});
Bus::fake();
Livewire::actingAs(User::findOrFail(2))->test(CreateReadyVideo::class)->assertForbidden();
$admin = User::findOrFail(1);
Livewire::actingAs($admin);

$disk = Storage::disk('public');
$upload = static fn (string $path): UploadedFile => UploadedFile::fake()
    ->createWithContent('synthetic.mp4', file_get_contents($path))->mimeType((new finfo(FILEINFO_MIME_TYPE))->file($path));
$queued = static fn (ReadyVideo $video): InspectReadyVideo => Bus::dispatched(InspectReadyVideo::class, fn (InspectReadyVideo $job) =>
    $job->videoId === $video->id && $job->storageKey === $video->storage_key)->sole();
$create = static function (string $title, string $path) use ($upload, $admin, $disk): ReadyVideo {
    $form = Livewire::test(CreateReadyVideo::class)->fillForm([
        'title' => $title, 'scope' => 'global', 'storage_key' => [$upload($path)],
    ])->call('create');
    verifyMedia($form->errors()->isEmpty(), 'Video upload form rejected the fixture: '.implode('; ', $form->errors()->all()));
    $video = ReadyVideo::where('title', $title)->sole();
    verifyMedia($video->status === 'validating' && $video->sha256 === null && $video->created_by === $admin->id
        && preg_match('~^ready-videos/originals/[a-zA-Z0-9_-]+\.mp4$~', $video->storage_key)
        && $disk->get($video->storage_key) === file_get_contents($path),
        'The create form did not persist verified fixture bytes and queue a new upload');

    return $video;
};

$valid = $create('Synthetic validation success', $paths['valid']);
$queued($valid)->handle();
$valid->refresh();
$expectedHash = hash_file('sha256', $paths['valid']);
verifyMedia($valid->status === 'ready' && $valid->sha256 === $expectedHash && $valid->error === null
    && $valid->media_info['width'] === 320 && $valid->media_info['height'] === 480
    && $valid->media_info['duration'] > 0 && $valid->media_info['duration'] < 1
    && $valid->media_info['bytes'] === filesize($paths['valid'])
    && $disk->get($valid->storage_key) === file_get_contents($paths['valid']),
    'ffprobe did not record the correct metadata and preserve the valid MP4');

// The signed preview generated by the real resource must authorize exactly
// this fixture's original bytes, not the private disk or a modified path.
$preview = ReadyVideoResource::preview($valid)->toHtml();
verifyMedia(preg_match('/src="([^"]+)"/', $preview, $src) === 1, 'Ready video has no signed preview');
$url = html_entity_decode($src[1], ENT_QUOTES);
verifyMedia(parse_url($url, PHP_URL_HOST) === 'localhost' && str_contains($url, 'signature='), 'The preview was not local or signed');
$kernel = app(Kernel::class);
$fetch = static function (string $url) use ($kernel, $app, $httpRedirector) {
    $app->instance('redirect', $httpRedirector);
    Redirect::clearResolvedInstance('redirect');
    $request = Request::create($url);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$served = $fetch($url);
verifyMedia($served->getStatusCode() === 200, 'The signed preview could not read the fixture from storage');
ob_start();
$served->sendContent();
verifyMedia(ob_get_clean() === file_get_contents($paths['valid']), 'Signed preview returned different bytes');

// The stored-file widgets must also sign their URLs, not only the separate player.
$thumbnailKey = 'ready-videos/thumbnails/synthetic-widget.png';
$thumbnail = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9ZlGkAAAAASUVORK5CYII=', true);
$disk->put($thumbnailKey, $thumbnail);
$valid->update(['thumbnail_key' => $thumbnailKey]);
$editSchema = Livewire::test(EditReadyVideo::class, ['record' => $valid->id])->instance()->getSchema('form');
foreach (['storage_key' => $valid->storage_key, 'thumbnail_key' => $thumbnailKey] as $field => $key) {
    $widget = $editSchema->getComponent(fn ($component) => $component instanceof \Filament\Forms\Components\FileUpload && $component->getName() === $field, withHidden: true);
    $file = $widget?->getUploadedFile($key, null);
    verifyMedia($widget?->getVisibility() === 'private' && is_array($file)
        && str_contains($file['url'], 'signature=') && $file['url'] !== $disk->url($key),
        'Stored '.$field.' widget did not request a signed URL');
    $response = $fetch($file['url']);
    verifyMedia($response->getStatusCode() === 200, 'Stored '.$field.' signed widget URL could not be read');
    ob_start();
    $response->sendContent();
    verifyMedia(ob_get_clean() === $disk->get($key), 'Stored '.$field.' widget returned different bytes');
}
verifyMedia($fetch($url.'&modified=1')->getStatusCode() === 403, 'Tampered preview URL was accepted');
Date::setTestNow(now()->addHours(2));
verifyMedia($fetch($url)->getStatusCode() === 403, 'Expired preview URL was accepted');
Date::setTestNow();

$before = ReadyVideo::count();
$badForm = Livewire::test(CreateReadyVideo::class)->fillForm([
    'title' => 'Synthetic non-video', 'scope' => 'global',
    'storage_key' => [UploadedFile::fake()->createWithContent('synthetic.txt', 'Not video bytes.')],
])->call('create');
verifyMedia(ReadyVideo::count() === $before
    && collect($badForm->errors()->keys())->contains(fn (string $field): bool => str_starts_with($field, 'data.storage_key')),
    'A non-video form upload did not trigger file validation');

$unsupported = $create('Synthetic unsupported codec', $paths['unsupported']);
$queued($unsupported)->handle();
$unsupported->refresh();
verifyMedia($unsupported->status === 'failed' && $unsupported->sha256 === null
    && str_contains((string) $unsupported->error, 'MP4 H.264')
    && $disk->get($unsupported->storage_key) === file_get_contents($paths['unsupported']),
    'An otherwise valid MP4 with the wrong codec did not fail safely');

$missingProbe = $create('Synthetic probe unavailable', $paths['valid']);
config(['services.ffmpeg.ffprobe_path' => $scratch.'/ffprobe-not-installed']);
$queued($missingProbe)->handle();
$missingProbe->refresh();
verifyMedia($missingProbe->status === 'failed' && $missingProbe->sha256 === null && filled($missingProbe->error)
    && $disk->get($missingProbe->storage_key) === file_get_contents($paths['valid']),
    'Missing configured ffprobe did not fail closed and preserve media');
config(['services.ffmpeg.ffprobe_path' => $probe]);

$replacement = $create('Synthetic replaced while queued', $paths['unsupported']);
$old = $queued($replacement);
$edit = Livewire::test(EditReadyVideo::class, ['record' => $replacement->id])
    ->fillForm(['storage_key' => [$upload($paths['valid'])]])->call('save');
verifyMedia($edit->errors()->isEmpty(), 'The replacement form rejected the fixture: '.implode('; ', $edit->errors()->all()));
$replacement->refresh();
verifyMedia($replacement->storage_key !== $old->storageKey && $replacement->status === 'validating'
    && $disk->get($replacement->storage_key) === file_get_contents($paths['valid']), 'Replacement did not store the new upload');
$old->handle();
$old->failed(new RuntimeException('Synthetic late failure'));
verifyMedia($replacement->fresh()->status === 'validating' && $replacement->fresh()->sha256 === null, 'A stale job modified the replacement');
$queued($replacement)->handle();
verifyMedia($replacement->fresh()->status === 'ready' && $replacement->fresh()->sha256 === $expectedHash
    && $disk->get($replacement->storage_key) === file_get_contents($paths['valid']),
    'The current replacement job did not approve the correct original video');

Bus::assertNotDispatched(SendReadyVideo::class);
verifyMedia($db->table('ready_video_campaigns')->count() === 0 && $db->table('ready_video_deliveries')->count() === 0
    && Http::recorded()->isEmpty() && Storage::disk('fixture-private')->allFiles() === [], 'A video upload triggered non-media work');
echo json_encode([
    'ready_video_media_checks' => [
        'staff_cannot_upload', 'admin_form_stores_original_and_queues_validation',
        'real_ffprobe_accepts_h264_aac_and_records_metadata',
        'local_signed_preview_serves_exact_bytes_and_rejects_tampering_and_expiry',
        'stored_video_widget_uses_signed_url_and_preserves_bytes',
        'stored_thumbnail_widget_uses_signed_url_and_preserves_bytes',
        'non_video_form_upload_rejected',
        'unsupported_codec_preserves_original_without_approval', 'missing_probe_preserves_original_without_approval',
        'stale_job_cannot_overwrite_replacement_and_current_job_validates',
        'no_campaign_or_post_queued',
    ],
    'original_bytes_unchanged' => true, 'http_requests_sent' => 0, 'real_post_jobs' => 0,
    'only_fixture_storage' => true, 'publication_ready' => false,
], JSON_THROW_ON_ERROR).PHP_EOL;
