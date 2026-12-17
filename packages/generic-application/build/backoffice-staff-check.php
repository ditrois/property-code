<?php

use App\BuildSafe\FixtureStaffRuntime;
use App\Filament\Resources\Kas\Pages\MonthlyIncome;
use App\Filament\Resources\People\Pages\CreatePeople;
use App\Filament\Resources\People\Pages\ViewPeople;
use App\Models\Kas;
use App\Models\KasUnit;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

return static function (Closure $request, Connection $db): array {
    verify($db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:', 'Backoffice proof must use empty synthetic SQLite');
    Bus::fake();
    $resources = [
        \App\Filament\Resources\People\PeopleResource::class,
        \App\Filament\Resources\Transactions\TransactionResource::class,
        \App\Filament\Resources\Kas\KasResource::class,
        \App\Filament\Resources\Users\UserResource::class,
        \App\Filament\Resources\Activities\ActivityResource::class,
        \App\Filament\Resources\Audios\AudioResource::class,
        \App\Filament\Resources\AuctionDeals\AuctionDealResource::class,
        \App\Filament\Resources\SocialMedia\SocialMediaResource::class,
        \App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource::class,
        \App\Filament\Resources\RiwayatCekLokasis\RiwayatCekLokasiResource::class,
        \App\Filament\Resources\TugasPostings\TugasPostingResource::class,
        \App\Filament\Resources\TugasLokasiBagikan\TugasLokasiBagikanResource::class,
        \App\Filament\Resources\TugasPostingRumah123\TugasPostingRumah123Resource::class,
        \App\Filament\Resources\TugasGambarUtama\TugasGambarUtamaResource::class,
        \App\Filament\Resources\AuctionSocialReviews\AuctionSocialReviewResource::class,
        \App\Filament\Resources\TugasUpdateStatuses\TugasUpdateStatusResource::class,
        \App\Filament\Resources\TugasLengkapiListing\TugasLengkapiListingResource::class,
        \App\Filament\Resources\BufferPosts\BufferPostResource::class,
        \App\Filament\Resources\TugasLengkapiLelang\TugasLengkapiLelangResource::class,
        \App\Filament\Resources\BufferAccounts\BufferAccountResource::class,
    ];
    $matrix = [];
    foreach (['Admin' => 1, 'Property Lister' => 2, 'Promotor' => 50, 'Social Media Manager' => 51] as $role => $id) {
        $db->table('users')->insertOrIgnore(['id' => $id, 'name' => 'Synthetic '.$role,
            'email' => 'synthetic-'.$id.'@example.invalid', 'role' => $role, 'password' => 'not-a-login-password']);
        Auth::guard('web')->setUser(User::findOrFail($id));
        foreach ($resources as $resource) {
            foreach (['index', 'create'] as $page) {
                if (! isset($resource::getPages()[$page])) {
                    continue;
                }
                $allowed = $resource::canAccess() && ($page === 'index' ? $resource::canViewAny() : $resource::canCreate());
                $status = $request($resource::getUrl($page, isAbsolute: false))->getStatusCode();
                verify($status === ($allowed ? 200 : 403), $role.' '.$resource.' '.$page.' returned '.$status);
                $matrix[] = ['resource' => $resource, 'page' => $page, 'role' => $role, 'status' => $status];
            }
        }
    }
    $admin = User::findOrFail(1);
    Auth::guard('web')->setUser($admin);
    Livewire::actingAs($admin);
    Livewire::test(\App\Filament\Resources\BufferAccounts\Pages\CreateBufferAccount::class)
        ->fillForm(['name' => 'Synthetic Buffer Native Form', 'access_token' => 'synthetic-account-token',
            'user_id' => $admin->id, 'is_active' => false, 'posts_per_day' => 1])
        ->call('create')->assertHasNoFormErrors();
    $nativeAccount = \App\Models\BufferAccount::where('name', 'Synthetic Buffer Native Form')->sole();
    Livewire::test(\App\Filament\Resources\BufferAccounts\Pages\EditBufferAccount::class, ['record' => $nativeAccount->id])
        ->fillForm(['name' => 'Synthetic Buffer Native Form Edited', 'access_token' => '', 'is_active' => false])
        ->call('save')->assertHasNoFormErrors();
    verify($nativeAccount->fresh()->name === 'Synthetic Buffer Native Form Edited'
        && $nativeAccount->fresh()->access_token === 'synthetic-account-token',
        'The full native Buffer account form failed to preserve an unchanged encrypted credential');
    $runtime = app(FixtureStaffRuntime::class);
    $before = count($runtime->buyers);
    Livewire::test(CreatePeople::class)->fillForm(['name' => 'Synthetic Backoffice Buyer',
        'whatsapp_number' => '080000000000', 'category' => 'Buyer'])->call('create')->assertHasNoFormErrors();
    $buyer = People::where('name', 'Synthetic Backoffice Buyer')->sole();
    verify(count($runtime->buyers) === $before + 1 && end($runtime->buyers) === $buyer->id,
        'The native buyer create screen did not hand off exactly once to its integration contract');
    Livewire::test(ViewPeople::class, ['record' => $buyer->id])->assertSee('Synthetic Backoffice Buyer');
    $unit = KasUnit::create(['name' => 'Synthetic Property', 'slug' => KasUnit::PROPERTY_SLUG]);
    Kas::create(['type' => Kas::TYPE_INCOME, 'category' => Kas::CATEGORY_COMMISSION, 'amount' => 1000,
        'description' => 'Synthetic isolated commission', 'transaction_date' => now(), 'kas_unit_id' => $unit->id]);
    Livewire::test(MonthlyIncome::class)->assertSet('profitShares.0.label', 'Synthetic recipient A')
        ->assertSet('profitShares.0.amount', 250.0)->assertSet('profitShares.1.amount', 500.0);
    verify(Http::recorded()->isEmpty(), 'Backoffice UI attempted an external request');
    Auth::guard('web')->setUser($admin);

    return ['native_role_matrix' => $matrix, 'checks' => [
        'twenty_backoffice_task_and_buffer_resource_index_and_create_gates_with_native_buffer_create_and_edit',
        'buyer_native_form_persists_synthetic_data',
        'buyer_queue_contract_called_once',
        'buyer_detail_and_native_comment_component_render',
        'finance_report_uses_injected_recipients_and_amounts',
        'no_external_http_or_real_job_transport',
    ]];
};
