<?php

declare(strict_types=1);

use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\Locations\Pages\EditLocation;
use App\Models\Location;
use App\Models\Rumah123Area;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

return static function (Closure $request): array {
    $admin = User::findOrFail(1);
    $staff = User::findOrFail(2);
    verify(Location::query()->count() === 0, 'Location fixture was not empty');
    Auth::guard('web')->setUser($staff);
    verify($request('/dashboard/locations/create')->getStatusCode() === 403, 'Non-admin was allowed to create a location');
    Livewire::actingAs($admin);
    verify($request('/dashboard/locations')->getStatusCode() === 200, 'The actual Location list did not render');

    $area = Rumah123Area::create(['id' => 9001, 'province_name' => 'Fixture Province', 'city_name' => 'Fixture City', 'area_name' => 'Fixture Area']);
    Livewire::test(CreateLocation::class)->fillForm(['name' => 'Synthetic Region'])
        ->call('create')->assertHasNoFormErrors();
    $parent = Location::query()->where('name', 'Synthetic Region')->sole();
    Livewire::test(CreateLocation::class)->fillForm(['name' => 'Synthetic Locality', 'parent_id' => $parent->id,
        'rumah123_area_id' => $area->id, 'rumah123_code' => 'FIXTURE-AREA'])
        ->call('create')->assertHasNoFormErrors();
    $child = Location::query()->where('name', 'Synthetic Locality')->sole();
    verify($child->full_path === 'Synthetic Region → Synthetic Locality'
        && $child->rumah123Area?->display_label === 'Fixture Area — Fixture City, Fixture Province'
        && $child->rumah123_code === 'FIXTURE-AREA', 'The synthetic area mapping or child path did not persist');
    Auth::guard('web')->setUser($staff);
    verify($request('/dashboard/locations/'.$parent->id.'/edit')->getStatusCode() === 403
        && $parent->fresh()->name === 'Synthetic Region', 'Non-admin accessed or changed location edit');
    Livewire::actingAs($admin);
    Livewire::test(EditLocation::class, ['record' => $parent->id])->fillForm(['name' => 'Renamed Region'])
        ->call('save')->assertHasNoFormErrors();
    verify($child->fresh()->full_path === 'Renamed Region → Synthetic Locality' && Location::query()->count() === 2,
        'Location rename did not update the child hierarchy');

    return ['admin_list', 'non_admin_create_denied', 'create_parent_and_child', 'persist_synthetic_area_mapping',
        'non_admin_edit_denied', 'rename_updates_descendant_path'];
};
