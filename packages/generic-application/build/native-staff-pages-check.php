<?php

declare(strict_types=1);

use App\BuildSafe\FixtureEditorWrites;
use App\Contracts\CatalogueModelWrites;
use App\Filament\Resources\Auctions\Pages\ViewAuction;
use App\Filament\Resources\Properties\Pages\ListProperties;
use App\Filament\Resources\Properties\Pages\ViewProperty;
use App\Jobs\GenerateRumah123Export;
use App\Jobs\ReconcileAuctionSocialQueue;
use App\Jobs\SyncAuctionsJob;
use App\Models\Auction;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

return static function (Closure $request, Connection $db): array {
    verify(! app()->bound(CatalogueModelWrites::class), 'Unexpected write adapter before staff flow proof');
    app()->instance(CatalogueModelWrites::class, new FixtureEditorWrites);
    Bus::fake();
    config(['rumah123.assignee' => 'fixture-reviewer']);
    $admin = User::findOrFail(1);
    $lister = User::findOrFail(2);
    $media = User::findOrFail(5);

    try {
        $property = Property::query()->where('title', 'Synthetic Editor Property Updated')->sole();
        $db->table('properties')->where('id', $property->id)->update(['status' => 'Published', 'verified_at' => now()]);
        $property->refresh();
        $lot = Auction::query()->where('external_id', 'fixture-editor-lot')->sole();
        $propertyPath = '/dashboard/properties/'.$property->slug;
        $auctionPath = '/dashboard/auctions/'.$lot->slug;

        Livewire::actingAs($admin);
        foreach (['/dashboard/properties' => $property->title, $propertyPath => $property->title,
            '/dashboard/auctions' => $lot->title, $auctionPath => $lot->title] as $path => $title) {
            $view = $request($path);
            verify($view->getStatusCode() === 200 && str_contains((string) $view->getContent(), $title),
                'Native staff route did not render the synthetic row: '.$path.' ('.$view->getStatusCode().')');
        }
        Livewire::test(ListProperties::class)->callAction('exportToRumah123');
        Bus::assertDispatchedTimes(GenerateRumah123Export::class, 1);
        Bus::assertDispatched(GenerateRumah123Export::class, static fn ($job): bool => $job->propertyId === null
            && $job->requestedByUserId === $admin->id);

        Livewire::actingAs($lister)->test(ListProperties::class)->assertActionHidden('exportToRumah123');
        Livewire::actingAs($admin);
        $params = ['from' => 'tugas-update-status'];
        Livewire::withQueryParams($params)->test(ViewProperty::class, ['record' => $property->slug])
            ->callAction('masih_dijual', ['photos' => []])->assertHasActionErrors(['photos']);
        verify($property->statusConfirmations()->count() === 0, 'Missing evidence unexpectedly persisted a confirmation');
        $file = UploadedFile::fake()->image('fixture-proof.png', 22, 22);
        $bytes = file_get_contents($file->getRealPath());
        Livewire::withQueryParams($params)->test(ViewProperty::class, ['record' => $property->slug])
            ->callAction('masih_dijual', ['photos' => [$file]])->assertHasNoActionErrors();
        $confirmation = $property->statusConfirmations()->sole();
        $key = $confirmation->photos[0] ?? '';
        verify($confirmation->confirmed_by === $admin->id && $confirmation->confirmed_status === 'Published'
            && str_starts_with($key, 'property/status-confirmations/') && Storage::disk('fixture-private')->get($key) === $bytes
            && ! Storage::disk('public')->exists($key) && $property->fresh()->status_updated_at !== null,
            'Availability action did not store exact evidence and status together');
        $proof = '/dashboard/property-status-confirmations/'.$confirmation->id.'/photos/0';
        verify($request($proof)->getStatusCode() === 200, 'Admin could not view stored proof');
        Auth::guard('web')->setUser($media);
        verify($request($proof)->getStatusCode() === 403, 'Media manager was allowed to view private availability evidence');

        Livewire::actingAs($lister)->test(ViewAuction::class, ['record' => $lot->slug])->assertActionHidden('social_approved');
        Livewire::actingAs($admin);
        $fingerprint = $lot->socialApprovalFingerprint();
        Livewire::test(ViewAuction::class, ['record' => $lot->slug])
            ->call('mountAction', 'social_approved', ['fingerprint' => $fingerprint])
            ->call('callMountedAction');
        $lot->refresh();
        verify($lot->social_review_status === 'approved' && $lot->social_reviewed_by === $admin->id
            && $lot->hasSocialApproval() && $lot->socialReviews()->count() === 1,
            'Native Auction approval did not persist an attributed review');
        Livewire::test(ViewAuction::class, ['record' => $lot->slug])
            ->call('mountAction', 'social_blocked', ['fingerprint' => $fingerprint])
            ->call('callMountedAction');
        $lot->refresh();
        verify($lot->social_review_status === 'blocked' && ! $lot->canBePostedToSocialMedia()
            && $lot->socialReviews()->count() === 2, 'Native Auction block did not persist or stop the synthetic lot');
        Bus::assertDispatchedTimes(ReconcileAuctionSocialQueue::class, 2);
        Bus::assertDispatched(ReconcileAuctionSocialQueue::class, static fn ($job): bool => $job->auctionId === $lot->id);
        Bus::assertNotDispatched(SyncAuctionsJob::class);
    } finally {
        app()->forgetInstance(CatalogueModelWrites::class);
    }

    return ['native_property_list_and_detail', 'native_auction_list_and_detail', 'admin_export_enqueues_only_fixture_job',
        'lister_export_hidden', 'availability_requires_photo', 'availability_persists_private_photo_and_actor',
        'evidence_denied_to_media_manager', 'auction_approval_and_block_with_audit', 'review_enqueue_without_execution'];
};
