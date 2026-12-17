<?php

declare(strict_types=1);

use App\BuildSafe\FixtureEditorWrites;
use App\Contracts\CatalogueModelWrites;
use App\Filament\Resources\Auctions\Pages\CreateAuction;
use App\Filament\Resources\Auctions\Pages\EditAuction;
use App\Filament\Resources\Properties\Pages\CreateProperty;
use App\Filament\Resources\Properties\Pages\EditProperty;
use App\Models\Auction;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use App\Services\AuctionSyncService;
use App\Support\PropertyPrimaryImage;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

return static function (Closure $request, Connection $db): array {
    verify(! app()->bound(CatalogueModelWrites::class), 'Unexpected existing editor write adapter');
    $adapter = new FixtureEditorWrites;
    app()->instance(CatalogueModelWrites::class, $adapter);
    // Earlier catalogue reads booted these models before any write binding was installed.
    $adapter->registerPropertyHooks();
    $public = Storage::disk('public');
    $private = Storage::disk('fixture-private');
    $admin = User::findOrFail(1);
    $lister = User::findOrFail(2);
    $promotor = User::findOrFail(3);
    $mediaManager = User::findOrFail(5);
    try {
        $nativeProperties = '/dashboard/properties';
        $nativeAuctions = '/dashboard/auctions';
        $category = PropertyCategory::query()->where('name', 'Renamed Synthetic Parent')->sole();
        $location = Location::query()->where('name', 'Renamed Region')->sole();
        $propertyTitle = 'Synthetic Editor Property 2,5 Are';

        Auth::guard('web')->setUser($mediaManager);
        verify($request($nativeProperties.'/create')->getStatusCode() === 403, 'Media manager gained Property create access');
        Livewire::actingAs($lister);
        verify($request($nativeProperties.'/create')->getStatusCode() === 200, 'Native Property create route failed to render');
        verify($request($nativeAuctions.'/create')->getStatusCode() === 403, 'Property lister gained Auction create access');
        Livewire::test(CreateProperty::class)->fillForm([
            'title' => $propertyTitle, 'type' => 'Dijual', 'category_id' => $category->id, 'location_id' => $location->id,
            'harga_per' => Property::HARGAPER_ARE, 'photos' => [UploadedFile::fake()->image('fixture-cover.png', 25, 25)],
        ])->call('create')->assertHasNoFormErrors();
        $property = Property::query()->where('title', $propertyTitle)->sole();
        $cover = $property->photos[0] ?? '';
        verify($property->status === 'Draft' && ! $property->isVerified()
            && $property->property_lister_id === $lister->id && $property->category_id === $category->id
            && $property->location_id === $location->id && str_contains($property->slug, '2-koma-5')
            && str_starts_with($cover, 'property/photos/') && $public->exists($cover) && ! $private->exists($cover),
            'Native Property create did not persist the expected draft, relations, slug and cover');

        $propertyPath = $nativeProperties.'/'.$property->slug.'/edit';
        Auth::guard('web')->setUser($promotor);
        verify($request($propertyPath)->getStatusCode() === 403, 'Unrelated promotor had edit access to the new Property');
        Livewire::actingAs($admin);
        verify($request($propertyPath)->getStatusCode() === 200, 'Native Property edit route failed to render');
        $selection = PropertyPrimaryImage::selectionForPath($cover, $property->photos, []);
        verify(is_string($selection), 'The native cover options did not include the saved image');
        Livewire::test(EditProperty::class, ['record' => $property->slug])->fillForm([
            'title' => 'Synthetic Editor Property Updated', 'primary_image_selection' => $selection,
            'photo_shm' => [UploadedFile::fake()->image('fixture-certificate.png', 23, 23)],
        ])->call('save')->assertHasNoFormErrors();
        $property->refresh();
        $shm = $property->photo_shm[0] ?? '';
        verify($property->title === 'Synthetic Editor Property Updated' && $property->primary_image === $cover
            && str_starts_with($shm, 'property/shm/') && $private->exists($shm) && ! $public->exists($shm)
            && $public->exists($cover) && $request('/properties/'.$property->slug.'/media/photo_shm/0')->getStatusCode() === 200,
            'Native Property edit did not retain its cover or isolate its document');

        verify($request($nativeAuctions.'/create')->getStatusCode() === 200, 'Native Auction create route failed to render');
        Livewire::test(CreateAuction::class)->fillForm([
            'title' => 'Synthetic Editor Auction', 'external_id' => 'fixture-editor-lot', 'harga_limit' => 123_000_000,
            'status' => Auction::STATUS_ACTIVE, 'tanggal_lelang' => '2027-01-11 12:30:45',
            'photos' => [UploadedFile::fake()->image('fixture-auction-cover.png', 24, 24)],
        ])->call('create')->assertHasNoFormErrors();
        $auction = Auction::query()->where('external_id', 'fixture-editor-lot')->sole();
        verify($auction->source === Auction::SOURCE_MANUAL && $auction->social_review_status === 'pending'
            && $auction->harga_limit === 123000000 && $public->exists($auction->photos[0] ?? ''),
            'Native Auction form did not create a manually owned lot with local cover and pending review');

        // Start from a synthetic upstream-owned lot so two native edit branches can be exercised.
        $db->table('auctions')->where('id', $auction->id)->update(['source' => Auction::SOURCE_UPSTREAM]);
        $auction->refresh();
        $auctionPath = $nativeAuctions.'/'.$auction->slug.'/edit';
        Auth::guard('web')->setUser($lister);
        verify($request($auctionPath)->getStatusCode() === 403, 'Property lister gained Auction edit access');
        Livewire::actingAs($admin);
        verify($request($auctionPath)->getStatusCode() === 200, 'Native Auction edit route failed to render');
        $upstreamBefore = $auction->getRawOriginal();
        Livewire::test(EditAuction::class, ['record' => $auction->slug])->fillForm([
            'zona' => 'Kuning', 'photo_bidang' => [UploadedFile::fake()->image('fixture-parcel.png', 26, 26)],
        ])->call('save')->assertHasNoFormErrors();
        $auction->refresh();
        $parcel = $auction->photo_bidang[0] ?? '';
        verify($auction->source === Auction::SOURCE_UPSTREAM,
            'Research-only edit detached the fixture; changed columns: '.implode(', ', array_keys(array_diff_assoc(
                $auction->getRawOriginal(), $upstreamBefore,
            ))));
        verify($auction->zona === 'Kuning' && str_starts_with($parcel, 'auction/bidang/')
            && $private->exists($parcel) && ! $public->exists($parcel), 'Native Auction research did not isolate the parcel file');
        Livewire::test(EditAuction::class, ['record' => $auction->slug])
            ->fillForm(['title' => 'Synthetic Editor Auction Updated'])
            ->call('save')->assertHasNoFormErrors();
        $auction->refresh();
        verify($auction->title === 'Synthetic Editor Auction Updated' && $auction->source === Auction::SOURCE_MANUAL
            && $auction->photo_bidang === [$parcel] && $private->exists($parcel),
            'Native Auction edit of an upstream-owned field did not detach safely and preserve the private parcel');

        // An internal note must not interrupt the next upstream update.
        $db->table('auctions')->where('id', $auction->id)->update(['source' => Auction::SOURCE_UPSTREAM]);
        $noteBefore = $auction->fresh()->getRawOriginal();
        Livewire::test(EditAuction::class, ['record' => $auction->slug])
            ->fillForm(['admin_notes' => 'Synthetic note only'])
            ->call('save')->assertHasNoFormErrors();
        $auction->refresh();
        verify($auction->source === Auction::SOURCE_UPSTREAM
            && array_diff(array_keys(array_diff_assoc($auction->getRawOriginal(), $noteBefore)), ['admin_notes', 'updated_at']) === [],
            'Note-only editing incorrectly detached the lot or changed other fields');
        config(['lelang.mirror_photos_to_s3' => false]);
        $synced = app(AuctionSyncService::class)->upsertOne([
            'id' => 'fixture-editor-lot', 'namaLotLelang' => 'Synthetic Editor Auction Refreshed',
            'nilaiLimit' => '124000000', 'photos' => $auction->photos,
        ]);
        $auction->refresh();
        verify($synced['operation'] === 'updated' && $auction->source === Auction::SOURCE_UPSTREAM
            && $auction->title === 'Synthetic Editor Auction Refreshed' && $auction->admin_notes === 'Synthetic note only',
            'The next fixture sync did not update the lot and preserve the internal note');
    } finally {
        app()->forgetInstance(CatalogueModelWrites::class);
    }

    return [
        'checks' => ['property_role_guards', 'property_native_draft_relations_and_cover', 'property_native_cover_and_private_certificate',
            'auction_role_guards', 'auction_native_manual_create', 'auction_local_research_keeps_upstream_ownership',
            'auction_material_edit_detaches_and_keeps_private_parcel', 'auction_note_only_remains_synced_and_note_survives_refresh'],
    ];
};
