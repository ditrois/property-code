<?php

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LelangDashboard;
use App\Filament\Pages\PublicSettings;
use App\Filament\Pages\RumahpostIntegration;
use App\Models\PublicSetting;
use App\Models\RumahpostConnection;
use App\Models\User;
use App\Services\Rumahpost\RumahpostClient;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

return static function (Closure $request, Connection $db): array {
    verify($db->getDatabaseName() === ':memory:', 'Only the synthetic staff database is permitted');
    $matrix = [];
    foreach (['Admin' => 1, 'Property Lister' => 2, 'Promotor' => 50, 'Social Media Manager' => 51] as $role => $id) {
        $user = User::findOrFail($id);
        Auth::guard('web')->setUser($user);
        Livewire::actingAs($user);
        foreach ([Dashboard::class, LelangDashboard::class, PublicSettings::class, RumahpostIntegration::class,
            \App\Filament\Pages\TugasPostingFbMarketplace::class, \App\Filament\Pages\TugasUpdateFbMarketplace::class] as $page) {
            $status = $request($page::getUrl(isAbsolute: false))->getStatusCode();
            verify($status === ($page::canAccess() ? 200 : 403), $role.' '.$page.' returned '.$status);
            $matrix[] = ['page' => $page, 'role' => $role, 'status' => $status];
        }
        foreach ((new ReflectionMethod(Dashboard::class, 'getHeaderWidgets'))->invoke(new Dashboard) as $widget) {
            if ($widget::canView()) {
                Livewire::test($widget)->assertStatus(200);
            }
        }
    }
    $admin = User::findOrFail(1);
    Auth::guard('web')->setUser($admin);
    Livewire::actingAs($admin);
    $settings = Livewire::test(PublicSettings::class);
    verify(json_decode($settings->get('data.jasa_kontraktor_images'), true) === ['images' => []],
        'Independent defaults must not reference private product photos');
    $urls = array_map(fn (int $i): string => 'https://media.fixture.invalid/image-'.$i.'.jpg', range(1, 10));
    $json = json_encode(['images' => $urls], JSON_THROW_ON_ERROR);
    $settings->fillForm(['jasa_kontraktor_source' => 'url', 'jasa_kontraktor_images' => $json])
        ->call('save')->assertHasNoFormErrors();
    verify(PublicSetting::valueFor(PublicSetting::JASA_KONTRAKTOR_IMAGES) === $json,
        'Native public settings did not persist the exact synthetic image list');
    $settings->fillForm(['jasa_kontraktor_images' => json_encode(['images' => array_slice($urls, 0, 9)])])
        ->call('save')->assertHasFormErrors(['jasa_kontraktor_images']);
    verify(PublicSetting::valueFor(PublicSetting::JASA_KONTRAKTOR_IMAGES) === $json,
        'Invalid image count replaced the valid synthetic configuration');
    verify(app(Kernel::class)->call('rumahpost:sync-daily') === 0 && RumahpostConnection::count() === 0,
        'An unconfigured RumahPost sync did not stay inert');
    verify($request('/oauth/rumahpost/callback?code=synthetic&state=wrong')->isRedirect(),
        'Invalid OAuth state must redirect without exchanging a code');
    verify(Http::recorded()->isEmpty(), 'Page rendering or disabled integration attempted HTTP');

    $factory = Http::getFacadeRoot();
    $old = config('rumahpost');
    $keys = [];
    config(['rumahpost.base_url' => 'https://portal.fixture.invalid', 'rumahpost.client_id' => 'synthetic-client',
        'rumahpost.client_secret' => 'synthetic-not-a-secret']);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(function ($outbound) use (&$keys) {
        verify($outbound->method() === 'POST' && $outbound->url() === 'https://portal.fixture.invalid/api/integrations/property/sync',
            'Unexpected synthetic integration destination');
        $keys[] = $outbound->header('Idempotency-Key')[0] ?? null;
        return Http::response(['synced' => 0, 'selected' => 0, 'archived' => 0]);
    });
    try {
        $connection = RumahpostConnection::create(['user_id' => $admin->id, 'access_token' => 'synthetic-token',
            'rumahpost_agent_id' => 'synthetic-agent', 'max_active_listings' => 1]);
        verify(! array_key_exists('access_token', $connection->toArray()), 'Connection serialization exposed its token');
        $client = app(RumahpostClient::class);
        $client->sync($connection, 'partial', [], 'synthetic-stable-idempotency-key');
        $client->sync($connection, 'partial', [], 'synthetic-stable-idempotency-key');
        verify($keys === ['synthetic-stable-idempotency-key', 'synthetic-stable-idempotency-key']
            && Http::recorded()->count() === 2, 'The actual HTTP client did not preserve the same retry key');
    } finally {
        RumahpostConnection::query()->delete();
        Http::swap($factory);
        config(['rumahpost' => $old]);
    }
    return ['native_role_matrix' => $matrix, 'checks' => [
        'six_custom_pages_across_four_staff_roles', 'private_image_defaults_absent',
        'native_public_settings_save_exact_synthetic_images', 'nine_images_rejected_without_overwrite',
        'unconfigured_daily_sync_is_noop', 'invalid_oauth_state_has_no_exchange',
        'real_http_client_mock_preserves_retry_key_and_hides_serialized_token',
    ], 'intercepted_mock_requests' => 2, 'external_requests' => 0];
};
