<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\PackageManifest;
use Monolog\Handler\NullHandler;

/**
 * Build/test entry point. Never load production bootstrap or configuration.
 * Its caller owns the isolated dependency install and must block network egress.
 * @param Closure(Connection): void $installFixture
 */
return static function (string $scratchPath, string $assetPath, Closure $installFixture): Application {
    $source = dirname(__DIR__);
    $scratch = realpath($scratchPath);
    $assets = realpath($assetPath);

    if (PHP_SAPI !== 'cli' || $scratch === false || $assets === false || ! is_dir($scratch)
        || scandir($scratch) !== ['.', '..'] || str_starts_with($scratch.'/', $source.'/')
        || str_starts_with($assets.'/', $source.'/') || ! is_file($assets.'/build/manifest.json')) {
        throw new InvalidArgumentException('The catalogue build requires CLI, fresh scratch storage, and separately built assets.');
    }

    foreach (['bootstrap/cache', 'config', 'storage/views', 'storage/media'] as $directory) {
        if (! mkdir($scratch.'/'.$directory, 0700, true)) {
            throw new RuntimeException('Cannot prepare isolated catalogue paths.');
        }
    }

    $app = Application::configure(basePath: $scratch)
        ->withProviders([], withBootstrapProviders: false)
        ->withRouting(web: $source.'/routes/catalogue.php')
        ->withMiddleware(static fn ($middleware) => null)
        ->withExceptions(function ($exceptions): void {
            $exceptions->report(static function (Throwable $error): void {
                while ($error->getPrevious() !== null) {
                    $error = $error->getPrevious();
                }
                // No fixture values, URLs, request headers or config in CI output.
                fwrite(STDERR, get_class($error).' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
            });
        })
        ->create();
    $app->useAppPath($source.'/app');
    $app->usePublicPath($assets);
    $app->useEnvironmentPath($scratch);
    $app->loadEnvironmentFrom('no-production-environment');
    $app->instance(PackageManifest::class, new class extends PackageManifest
    {
        public function __construct() {}

        public function providers() { return []; }

        public function aliases() { return []; }
    });
    $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($source, $scratch): void {
        $app['config']->set([
            'app.env' => 'testing', 'app.debug' => false, 'app.url' => 'http://localhost',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'cache.default' => 'array', 'session.driver' => 'array',
            'database.default' => 'sqlite',
            'database.connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']],
            'filesystems.default' => 'public',
            'filesystems.disks' => ['public' => ['driver' => 'local', 'root' => $scratch.'/storage/media', 'url' => 'http://localhost/storage']],
            'media.public_disk' => 'public', 'media.private_disk' => 'public', 'media.derivative_disk' => 'public',
            'catalogue-profile' => ['name' => 'Property Catalogue', 'external_assets' => false],
            'mail.default' => 'array', 'queue.default' => 'null',
            'view.paths' => [$source.'/resources/views'], 'view.compiled' => $scratch.'/storage/views',
            'logging.default' => 'silent', 'logging.channels.silent' => ['driver' => 'monolog', 'handler' => NullHandler::class],
        ]);
    });

    $app->make(Kernel::class)->bootstrap();
    $database = $app['db']->connection();
    if ($database->getDriverName() !== 'sqlite' || $database->getConfig('database') !== ':memory:') {
        throw new LogicException('Catalogue build requires in-memory SQLite.');
    }

    $installFixture($database);
    // Read-only once fixtures are loaded, including direct SQL writes that
    // bypass Eloquent. This is not a substitute for network/process isolation.
    $database->statement('PRAGMA query_only = ON');

    return $app;
};
