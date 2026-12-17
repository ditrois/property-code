<?php

declare(strict_types=1);

use App\BuildSafe\BuildPanelProvider;
use App\Console\Commands\EnforceAuctionSocialApproval;
use App\Console\Commands\ReadyVideoTick;
use App\Http\Controllers\Api\LelangIngestController;
use App\Http\Controllers\Api\ResourceApiController;
use App\Http\Controllers\MarketplaceLedgerExportController;
use App\Http\Controllers\PropertyMediaDownloadController;
use App\Http\Controllers\PropertyPrivateMediaController;
use App\Http\Controllers\PropertyStatusConfirmationPhotoController;
use App\Http\Controllers\Rumah123ExportDownloadController;
use App\Http\Middleware\EnsureApiWriteToken;
use App\Http\Middleware\EnsureLelangIngestToken;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Support\Facades\Route;

return static function (string $scratch, string $public): Application {
    if (PHP_SAPI !== 'cli' || ! is_dir($scratch) || scandir($scratch) !== ['.', '..'] || ! is_dir($public)) {
        throw new RuntimeException('This application assembly is for isolated CLI checks only.');
    }
    $root = dirname(__DIR__);
    foreach (['bootstrap/cache', 'config', 'storage/views', 'storage/media', 'storage/framework/cache'] as $path) {
        if (! mkdir($scratch.'/'.$path, 0700, true)) {
            throw new RuntimeException('Unable to prepare isolated application paths.');
        }
    }
    if (! copy($root.'/composer.json', $scratch.'/composer.json') || ! symlink($root.'/app', $scratch.'/app')) {
        throw new RuntimeException('Unable to link the reviewed package into the scratch application.');
    }

    $app = Application::configure(basePath: $scratch)
        ->withCommands([EnforceAuctionSocialApproval::class, ReadyVideoTick::class, \App\Console\Commands\RumahpostSyncDaily::class,
            \App\Console\Commands\BufferGenerateSlots::class, \App\Console\Commands\BufferAutoPost::class,
            \App\Console\Commands\BufferCleanupOldVideos::class, \App\Console\Commands\Rumah123CleanupExports::class,
            \App\Console\Commands\ExpirePassedAuctions::class, \App\Console\Commands\MirrorLelangPhotos::class,
            \App\Console\Commands\CleanupAuctionSocialPosts::class])
        ->withProviders([BuildPanelProvider::class], withBootstrapProviders: false)
        ->withRouting(using: static function () use ($root): void {
            Route::middleware('web')->group($root.'/routes/catalogue.php');
            Route::get('/dashboard/marketplace-ledger-export', MarketplaceLedgerExportController::class)
                ->middleware(['web', 'auth'])->name('marketplace-ledger-export');
            Route::middleware(['web', 'auth'])->group(static function (): void {
                Route::get('/oauth/rumahpost/redirect', [\App\Http\Controllers\Oauth\RumahpostOAuthController::class, 'redirect'])->name('oauth.rumahpost.redirect');
                Route::get('/oauth/rumahpost/callback', [\App\Http\Controllers\Oauth\RumahpostOAuthController::class, 'callback'])->name('oauth.rumahpost.callback');
                Route::post('/dashboard/impersonate/{user}', [\App\Http\Controllers\ImpersonationController::class, 'start'])->whereNumber('user')->name('impersonate.start');
                Route::post('/dashboard/leave-impersonation', [\App\Http\Controllers\ImpersonationController::class, 'stop'])->name('impersonate.stop');
                Route::get('/properties/{property}/media/{category}/download', PropertyMediaDownloadController::class)
                    ->name('properties.media.download');
                Route::get('/properties/{property}/media/{category}/{photo}', PropertyPrivateMediaController::class)
                    ->whereNumber('photo')->name('properties.media.private');
                Route::get('/dashboard/property-status-confirmations/{confirmation}/photos/{photo}', PropertyStatusConfirmationPhotoController::class)
                    ->whereNumber('photo')->name('property-status-confirmations.photo');
                Route::get('/properties/{property}/rumah123-export/download', Rumah123ExportDownloadController::class)
                    ->name('properties.rumah123-export.download');
            });
            Route::middleware(['api', EnsureLelangIngestToken::class])->prefix('api/v1/lelang')->group(static function (): void {
                Route::post('/session', [LelangIngestController::class, 'startSession']);
                Route::post('/ingest', [LelangIngestController::class, 'ingest']);
                Route::post('/finalize', [LelangIngestController::class, 'finalize']);
            });
            // Restrict the configurable writer to the one audited fixture resource.
            Route::middleware(['api', EnsureApiWriteToken::class])->prefix('api/v1')->group(static function (): void {
                Route::post('/{resource}', [ResourceApiController::class, 'store'])->where('resource', 'property-categories');
                Route::patch('/{resource}/{id}', [ResourceApiController::class, 'update'])->where('resource', 'property-categories')->whereNumber('id');
                Route::delete('/{resource}/{id}', [ResourceApiController::class, 'destroy'])->where('resource', 'property-categories')->whereNumber('id');
            });
        })
        ->withMiddleware(static fn ($middleware) => $middleware->redirectGuestsTo('/dashboard/login'))
        ->withExceptions(static function ($exceptions): void {
            $exceptions->report(static function (Throwable $error): void {
                while ($error->getPrevious() !== null) {
                    $error = $error->getPrevious();
                }
                fwrite(STDERR, get_class($error).' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
            });
        })->create();
    $app->useAppPath($root.'/app');
    $app->usePublicPath($public);
    $app->useEnvironmentPath($scratch);
    $app->loadEnvironmentFrom('nonexistent-environment');
    $app->instance(PackageManifest::class, new PackageManifest(new Filesystem(), $root, $scratch.'/bootstrap/cache/packages.php'));
    $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($root, $scratch): void {
        $app->detectEnvironment(static fn (): string => 'testing');
        $app['config']->set([
            'app.env' => 'testing', 'app.debug' => false, 'app.url' => 'http://localhost',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'auth.providers.users.model' => User::class, 'session.driver' => 'array', 'cache.default' => 'array',
            'filament.default_filesystem_disk' => 'public',
            'database.default' => 'sqlite', 'database.connections' => [
                'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            ],
            'filesystems.default' => 'public', 'filesystems.disks' => [
                'public' => ['driver' => 'local', 'root' => $scratch.'/storage/media', 'url' => 'http://localhost/storage', 'serve' => true],
                's3' => ['driver' => 'local', 'root' => $scratch.'/storage/media', 'url' => 'http://localhost/storage', 'throw' => true],
                'local' => ['driver' => 'local', 'root' => $scratch.'/storage/fixture-private', 'throw' => true],
                'fixture-private' => ['driver' => 'local', 'root' => $scratch.'/storage/fixture-private', 'throw' => true],
            ],
            'media.public_disk' => 'public', 'media.private_disk' => 'fixture-private', 'media.derivative_disk' => 'public',
            'media.private_prefixes' => ['property/shm/', 'property/zona/', 'property/status-confirmations/', 'auction/bidang/'],
            'catalogue-profile' => ['name' => 'Property Catalogue', 'external_assets' => false],
            'queue.default' => 'null', 'mail.default' => 'array', 'broadcasting.default' => 'null',
            'view.paths' => [$root.'/resources/views'], 'view.compiled' => $scratch.'/storage/views',
            'logging.default' => 'single', 'logging.channels.single.path' => $scratch.'/storage/build.log',
        ]);
    });
    $app->make(Kernel::class)->bootstrap();

    return $app;
};
