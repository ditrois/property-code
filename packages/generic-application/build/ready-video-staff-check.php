<?php

declare(strict_types=1);

use App\BuildSafe\FixtureBufferTransport;
use App\Filament\Resources\ReadyVideoCampaigns\Pages\CreateReadyVideoCampaign;
use App\Filament\Resources\ReadyVideoDeliveries\Pages\ListReadyVideoDeliveries;
use App\Jobs\InspectReadyVideo;
use App\Jobs\SendReadyVideo;
use App\Models\BufferAccount;
use App\Models\ReadyVideo;
use App\Models\ReadyVideoCampaign;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

return static function (Closure $request, Connection $db): array {
    verify(app()->environment('testing') && $db->getDatabaseName() === ':memory:', 'Ready Video staff proof is synthetic-only');
    $admin = User::findOrFail(1);
    $staff = User::findOrFail(2);
    $pages = ['/dashboard/ready-videos', '/dashboard/ready-video-campaigns', '/dashboard/ready-video-deliveries'];
    Auth::guard('web')->setUser($staff);
    foreach ($pages as $path) {
        verify($request($path)->getStatusCode() === 403, 'Non-admin reached a Ready Video screen: '.$path);
    }
    Livewire::actingAs($staff)->test(CreateReadyVideoCampaign::class)->assertForbidden();
    Livewire::actingAs($admin);
    foreach ($pages as $path) {
        verify($request($path)->getStatusCode() === 200, 'Admin could not load a Ready Video screen: '.$path);
    }

    $buffer = app(FixtureBufferTransport::class);
    $account = BufferAccount::where('name', 'Synthetic Buffer Ready Video')->sole();
    $campaign = ReadyVideoCampaign::where('title', 'Synthetic Ready Video two-destinations')->sole();
    $videoUrl = '/dashboard/ready-videos/'.$campaign->ready_video_id.'/edit';
    verify($request($videoUrl)->getStatusCode() === 403, 'Admin could edit a video already linked to a campaign');
    $dispatcher = Bus::getFacadeRoot();
    Bus::fake([InspectReadyVideo::class, SendReadyVideo::class]);
    try {
        $newVideo = ReadyVideo::create([
            'title' => 'Synthetic Ready Video pending inspection', 'storage_key' => 'ready-videos/originals/synthetic-unvalidated.mp4',
            'scope' => 'global', 'property_ids' => [], 'status' => 'ready', 'sha256' => str_repeat('a', 64),
        ]);
        verify($newVideo->status === 'validating' && $newVideo->sha256 === null, 'Uninspected media was incorrectly ready');
        Bus::assertDispatched(InspectReadyVideo::class, fn (InspectReadyVideo $job) => $job->videoId === $newVideo->id);
        $before = ReadyVideoCampaign::count();
        $form = Livewire::test(CreateReadyVideoCampaign::class)->fillForm([
            'title' => 'Synthetic Ready Video saved draft', 'ready_video_id' => $campaign->ready_video_id,
            'caption' => 'Synthetic Ready Video default caption', 'starts_at' => now()->addDay()->startOfMinute(),
            'expires_at' => now()->addDays(2)->startOfMinute(), 'recurrence' => 'once',
            'targets' => [['buffer_account_id' => $account->id, 'caption' => 'Synthetic Ready Video custom caption']],
        ]);
        // Filament clears the channel when the account first changes. Choose
        // the channel as a separate interaction, as on the real form.
        $firstTarget = array_key_first($form->get('data.targets'));
        $form->set('data.targets.'.$firstTarget.'.channel_id', 'fixture-ready-fb');
        $selectAll = TestAction::make('selectAllTargets')->schemaComponent('targets');
        $form->callAction($selectAll)->callAction($selectAll)->assertNotified('Tujuan dipilih; belum disimpan atau diaktifkan');
        $targets = array_values($form->get('data.targets'));
        verify(ReadyVideoCampaign::count() === $before, 'Select all saved the draft prematurely');
        $byChannel = array_column($targets, 'caption', 'channel_id');
        verify(count($targets) === 2 && array_key_exists('fixture-ready-fb', $byChannel) && array_key_exists('fixture-ready-ig', $byChannel),
            'Select all duplicated or lost an expected channel');
        verify($byChannel['fixture-ready-fb'] === 'Synthetic Ready Video custom caption',
            'Select all lost the custom caption');
        $form->call('create')->assertHasNoFormErrors();
        $saved = ReadyVideoCampaign::where('title', 'Synthetic Ready Video saved draft')->sole();
        verify($saved->status === 'draft' && $saved->next_due_at === null && $saved->deliveries()->count() === 0
            && $saved->created_by === $admin->id, 'Saving the campaign did not create an attributed, inactive draft');

        $unknown = $campaign->deliveries()->where('channel_id', 'fixture-ready-ig')->sole();
        $unknown->update(['started_at' => now()->subMinutes(5)]);
        $resolve = TestAction::make('resolve')->table($unknown);
        $history = Livewire::test(ListReadyVideoDeliveries::class);
        $history->callAction($resolve, data: ['published_url' => null, 'evidence' => 'Synthetic evidence from fixture platform.'])
            ->assertNotified('Tunggu sebelum menyatakan tidak tayang');
        verify($unknown->fresh()->status === 'uncertain', 'Recent uncertain delivery was canceled prematurely');
        $unknown->update(['started_at' => now()->subMinutes(20)]);
        $history->callAction($resolve, data: ['published_url' => null, 'evidence' => 'Synthetic evidence from fixture platform.'])
            ->assertHasNoActionErrors();
        verify($unknown->fresh()->status === 'canceled'
            && $db->table('ready_video_audits')->where('ready_video_campaign_id', $campaign->id)
                ->where('user_id', $admin->id)->where('action', 'manual_delivery_resolution')->count() === 1
            && $buffer->readyVideoWrites === [], 'Manual resolution replayed a post or lacked attributed evidence');
        Bus::assertNotDispatched(SendReadyVideo::class);
    } finally {
        Bus::swap($dispatcher);
    }

    return ['non_admin_denied', 'admin_screens_render', 'used_video_cannot_be_edited',
        'new_video_queues_inspection_only', 'select_all_keeps_custom_caption_and_does_not_save', 'campaign_form_saves_draft_only',
        'early_manual_resolution_held_then_evidence_audited_without_resend'];
};
