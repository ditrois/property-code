<?php

declare(strict_types=1);

use App\Filament\Resources\PropertyCategories\Pages\CreatePropertyCategory;
use App\Filament\Resources\PropertyCategories\Pages\EditPropertyCategory;
use App\Models\PropertyCategory;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

return static function (Closure $request, Connection $database): array {
    verify($database->table('property_categories')->count() === 0, 'Category fixture is not empty');
    verify(config('filesystems.default') === 'public' && config('filesystems.disks.public.driver') === 'local',
        'Category storage must use only the local fixture disk');
    $admin = User::findOrFail(1);
    Auth::forgetGuards();
    verify($request('/dashboard/property-categories/create')->isRedirect('http://localhost/dashboard/login'),
        'Guest was allowed to access category creation');
    Auth::guard('web')->setUser(User::findOrFail(2));
    verify($request('/dashboard/property-categories/create')->getStatusCode() === 403,
        'Non-admin was allowed to access category creation');
    verify($database->table('property_categories')->count() === 0, 'Rejected create paths changed the database');

    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Livewire::actingAs($admin);
    Livewire::test(CreatePropertyCategory::class)
        ->set('data.name', 'Synthetic Parent')
        ->set('data.slug', 'synthetic-parent')
        ->call('create');
    $parent = PropertyCategory::query()->where('slug', 'synthetic-parent')->sole();
    verify($parent->full_path === 'Synthetic Parent', 'Create page did not persist the parent path');

    // Livewire handles an ordinary form upload; only the generated fixture image can reach local storage.
    Livewire::test(CreatePropertyCategory::class)
        ->set('data.name', 'Synthetic Child')
        ->set('data.slug', 'synthetic-child')
        ->set('data.parent_id', $parent->id)
        ->set('data.image', [UploadedFile::fake()->image('fixture.png', 24, 24)])
        ->call('create');
    $child = PropertyCategory::query()->where('slug', 'synthetic-child')->sole();
    verify($child->full_path === 'Synthetic Parent → Synthetic Child', 'Create page did not persist the child path');
    verify(is_string($child->image) && str_starts_with($child->image, 'property/category/')
        && Storage::disk('public')->exists($child->image), 'Fixture image did not persist on the local disk');
    $image = getimagesizefromstring(Storage::disk('public')->get($child->image));
    verify($image !== false && $image[0] === 24 && $image[1] === 24 && $image[2] === IMAGETYPE_PNG,
        'The stored image did not match the fixture PNG');

    Livewire::test(CreatePropertyCategory::class)
        ->set('data.name', 'Duplicate Slug Fixture')
        ->set('data.slug', 'synthetic-child')
        ->call('create')
        ->assertHasErrors(['data.slug' => ['unique']]);
    verify($database->table('property_categories')->count() === 2
        && ! PropertyCategory::query()->where('name', 'Duplicate Slug Fixture')->exists(),
        'Duplicate slug attempt changed committed rows');

    Auth::guard('web')->setUser(User::findOrFail(2));
    verify($request('/dashboard/property-categories/'.$parent->id.'/edit')->getStatusCode() === 403,
        'Non-admin was allowed to access category editing');
    verify($parent->fresh()->name === 'Synthetic Parent', 'Rejected edit path changed the record');
    Livewire::actingAs($admin);
    Livewire::test(EditPropertyCategory::class, ['record' => $parent->id])
        ->set('data.name', 'Renamed Synthetic Parent')
        ->call('save');
    verify($parent->fresh()->name === 'Renamed Synthetic Parent'
        && $child->fresh()->full_path === 'Renamed Synthetic Parent → Synthetic Child',
        'Edit did not persist the rename and update the descendant path');
    verify($database->table('activity_log')->where('subject_type', PropertyCategory::class)
        ->where('causer_id', $admin->id)->whereIn('event', ['created', 'updated'])->count() >= 3,
        'Category writes were not attributed to the synthetic admin');

    return ['guest_redirect', 'non_admin_create_and_edit_403', 'create_parent_and_child', 'local_png_upload',
        'duplicate_slug_rejected', 'edit_refreshes_descendant_path', 'audit_log_admin_attribution'];
};
