<?php

declare(strict_types=1);

use App\BuildSafe\Recurring\RecurringSchedule;
use App\BuildSafe\Recurring\RecurringTaskCatalog;
use App\BuildSafe\Recurring\RecurringTaskSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

function verify(bool $condition, string $failure): void
{
    if (! $condition) {
        fwrite(STDERR, $failure.PHP_EOL);
        exit(1);
    }
}

$root = dirname(__DIR__);
$scratch = realpath($argv[1] ?? '');
$public = realpath($argv[2] ?? '');
verify($scratch !== false && $public !== false && $scratch !== $public, 'Use separate scratch and asset directories');
foreach (['.env', '.git', 'runtime/private', 'app/PrivateRuntime', 'database/migrations', 'public/adminer.php'] as $excluded) {
    verify(! file_exists($root.'/'.$excluded), 'Unexpected private input in package: '.$excluded);
}
require $root.'/vendor/autoload.php';
$boot = require __DIR__.'/boot.php';
$app = $boot($scratch, $public);
Http::preventStrayRequests();
Http::fake(static function (): never {
    verify(false, 'Unexpected outbound HTTP invocation');
    exit(1);
});
Process::preventStrayProcesses();
Process::fake(static function (): never {
    verify(false, 'Unexpected external process invocation');
    exit(1);
});
$kernel = $app->make(Kernel::class);
$database = $app['db']->connection();
verify($app->environment('testing') && $database->getDriverName() === 'sqlite' && $database->getConfig('database') === ':memory:',
    'Fixture application is not isolated');
$database->unprepared(file_get_contents($root.'/build/schema-only.sql'));
verify($app->make(ConsoleKernel::class)->call('filament:assets') === 0, 'Filament assets failed to generate from the package');

$database->table('users')->insert([
    ['id' => 1, 'name' => 'Synthetic Admin', 'email' => 'admin@example.invalid', 'role' => 'Admin', 'password' => Hash::make('fixture-only-password')],
    ['id' => 2, 'name' => 'Synthetic Staff', 'email' => 'staff@example.invalid', 'role' => 'Property Lister', 'password' => Hash::make('fixture-only-password')],
]);
$payload = ['version' => 1, 'assignments' => [['account' => 'Synthetic Fixture', 'property_id' => 7]]];
$database->table('recurring_issue_states')->insert([
    'key' => 'marketplace-properties', 'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
    'created_at' => '2026-12-16 00:00:00', 'updated_at' => '2026-12-16 00:00:00',
]);
$before = (array) $database->table('recurring_issue_states')->first();

$app->instance('request', Request::create('http://localhost/'));
$httpRedirector = $app->make('redirect');
$request = static function (string $path, string $method = 'GET', array $payload = [], array $headers = []) use ($kernel, $app, $httpRedirector) {
    // Filament's in-process Livewire harness can leave a component redirector
    // behind; direct HTTP requests must use Laravel's normal redirector.
    $app->instance('redirect', $httpRedirector);
    \Illuminate\Support\Facades\Redirect::clearResolvedInstance('redirect');
    $server = [];
    if ($method !== 'GET') {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    }
    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }
    $request = Request::create('http://localhost'.$path, $method, [], [], [], $server,
        $method === 'GET' ? null : json_encode($payload, JSON_THROW_ON_ERROR));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$responses = [];
foreach (['/' => 200, '/properties' => 200, '/lelang' => 200, '/dashboard/login' => 200] as $path => $expected) {
    $responses[$path] = $request($path)->getStatusCode();
    verify($responses[$path] === $expected, $path.' returned '.$responses[$path]);
}
$ledger = '/dashboard/marketplace-ledger-export?ledger=marketplace-properties';
verify($request($ledger)->isRedirect('http://localhost/dashboard/login'), 'Guest ledger access was not rejected');
Auth::guard('web')->setUser(User::findOrFail(2));
verify($request($ledger)->getStatusCode() === 403, 'Non-admin ledger access was not rejected');
Auth::guard('web')->setUser(User::findOrFail(1));
$dashboard = $request('/dashboard/property-categories');
verify($dashboard->getStatusCode() === 200 && str_contains((string) $dashboard->getContent(), 'Synthetic Admin'),
    'Authenticated Filament resource did not render');
$categoryChecks = (require __DIR__.'/admin-category-check.php')($request, $database);
$locationChecks = (require __DIR__.'/location-check.php')($request);
$privateMediaChecks = (require __DIR__.'/private-media-check.php')($request, $database);

$source = new RecurringTaskSource($root.'/build/fixtures/recurring-issues');
$tasks = (new RecurringTaskCatalog($source))->all();
verify(array_column($tasks, 'id') === ['synthetic.daily-review'], 'Unexpected tasks in the synthetic catalogue');
$due = (new RecurringSchedule())->latestDue($tasks[0], CarbonImmutable::parse('2026-12-16T01:00:00Z'), CarbonImmutable::parse('2026-12-01T00:00:00Z'));
verify($due?->toIso8601ZuluString() === '2026-12-16T00:00:00Z' && str_contains($source->template($tasks[0]['body_template']), 'Synthetic checkout fixture'),
    'Fixture scheduler did not compute its expected due occurrence');
verify((int) $database->table('recurring_issue_runs')->count() === 0, 'Scheduler plan wrote execution state');
$schedulerChecks = (require __DIR__.'/scheduler-write-check.php')($source, $tasks[0], $due);
$integrationChecks = (require __DIR__.'/integration-check.php')($request, $scratch);
$inventoryChecks = (require __DIR__.'/inventory-api-check.php')($request);
$nativeEditorChecks = (require __DIR__.'/native-editor-check.php')($request, $database);
$nativeStaffChecks = (require __DIR__.'/native-staff-pages-check.php')($request, $database);
$exportChecks = (require __DIR__.'/rumah123-export-check.php')($request, $database, $scratch);
$auctionReconciliationChecks = (require __DIR__.'/auction-reconciliation-check.php')($database);
$auctionPublishChecks = (require __DIR__.'/auction-publish-check.php')($database);
$manualAuctionChecks = (require __DIR__.'/auction-test-post-check.php')($request, $database);
$readyVideoChecks = (require __DIR__.'/ready-video-scheduler-check.php')($database);
$readyVideoStaffChecks = (require __DIR__.'/ready-video-staff-check.php')($request, $database);
$backofficeStaffChecks = (require __DIR__.'/backoffice-staff-check.php')($request, $database);
$customStaffPageChecks = (require __DIR__.'/custom-staff-pages-check.php')($request, $database);
$schedulerLifecycleChecks = (require __DIR__.'/scheduler-lifecycle-check.php')($database);
$auctionCleanupCommandChecks = (require __DIR__.'/auction-cleanup-command-check.php')($database);
$database->statement('PRAGMA query_only = ON');
$export = $request($ledger);
verify($export->getStatusCode() === 200 && $export->headers->get('content-type') === 'application/json', 'Ledger download failed');
ob_start();
$export->sendContent();
$body = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
verify($body['payload'] === $payload && $body['read_only'] === true, 'Ledger payload or read-only marker changed');
verify((array) $database->table('recurring_issue_states')->first() === $before, 'Read-only export changed the fixture state');
verify(Http::recorded()->isEmpty(), 'Http client recorded an outbound request');

echo json_encode([
    'http_public_and_login' => $responses, 'filament_resource' => 'property-categories',
    'filament_category_writes' => $categoryChecks,
    'filament_location_writes' => $locationChecks, 'private_media_checks' => $privateMediaChecks,
    'ledger_export_roles' => ['guest_redirect', 'non_admin_403', 'admin_read_only'],
    'scheduler_scope' => 'single_synthetic_template_and_run_reconciliation', 'scheduler_writes' => $schedulerChecks, 'ledger_unchanged' => true,
    'integration_checks' => $integrationChecks, 'inventory_api_checks' => $inventoryChecks,
    'native_editor_checks' => $nativeEditorChecks,
    'native_staff_checks' => $nativeStaffChecks,
    'rumah123_export_checks' => $exportChecks,
    'auction_reconciliation_checks' => $auctionReconciliationChecks,
    'auction_publish_checks' => $auctionPublishChecks,
    'auction_manual_test_post' => $manualAuctionChecks,
    'ready_video_scheduler' => $readyVideoChecks,
    'ready_video_staff' => $readyVideoStaffChecks,
    'backoffice_staff' => $backofficeStaffChecks,
    'custom_staff_pages' => $customStaffPageChecks,
    'scheduler_lifecycle' => $schedulerLifecycleChecks,
    'auction_cleanup_command' => $auctionCleanupCommandChecks,
    'http_requests_sent' => 0, 'external_processes_started' => 0,
    'full_application_coverage' => false, 'publication_ready' => false,
], JSON_THROW_ON_ERROR).PHP_EOL;
