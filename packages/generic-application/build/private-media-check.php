<?php

declare(strict_types=1);

use App\BuildSafe\EditFixturePropertyDocuments;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

return static function (Closure $request, Connection $database): array {
    $database->table('users')->insert([
        ['id' => 3, 'name' => 'Fixture Owner', 'email' => 'owner@example.invalid', 'role' => 'Promotor', 'password' => 'not-an-auth-password'],
        ['id' => 4, 'name' => 'Fixture Colleague', 'email' => 'colleague@example.invalid', 'role' => 'Promotor', 'password' => 'not-an-auth-password'],
        ['id' => 5, 'name' => 'Fixture Media', 'email' => 'media@example.invalid', 'role' => 'Social Media Manager', 'password' => 'not-an-auth-password'],
    ]);
    $slug = 'fixture-private-documents';
    $id = $database->table('properties')->insertGetId([
        'title' => 'Synthetic Documents', 'slug' => $slug, 'type' => 'Dijual', 'property_lister_id' => 3,
        'photos' => json_encode(['property/photos/public-fixture.png'], JSON_THROW_ON_ERROR),
    ]);
    $record = Property::findOrFail($id);
    $base = '/properties/'.$slug.'/media';
    $admin = User::findOrFail(1);
    $private = Storage::disk('fixture-private');
    $public = Storage::disk('public');
    $private->buildTemporaryUrlsUsing(fn (string $key): string => 'https://preview.fixture.invalid/'.rawurlencode($key));
    $public->put('property/photos/public-fixture.png', 'synthetic-public-image');
    verify($private->allFiles() === [], 'Private fixture storage was not empty');

    Auth::forgetGuards();
    verify($request($base.'/photo_shm/0')->isRedirect('http://localhost/dashboard/login'), 'Guest was allowed to view private media');
    Auth::guard('web')->setUser(User::findOrFail(2));
    verify($request('/dashboard/fixture-property-documents/'.$slug.'/edit')->getStatusCode() === 403,
        'Non-admin was allowed into the fixture document editor');
    Livewire::actingAs($admin);
    $input = UploadedFile::fake()->image('synthetic-document.png', 18, 18);
    $bytes = file_get_contents($input->getRealPath());
    Livewire::test(EditFixturePropertyDocuments::class, ['record' => $slug])
        ->fillForm(['photo_shm' => [$input], 'photo_zona' => [UploadedFile::fake()->image('synthetic-zone.png', 20, 20)]])
        ->call('save')->assertHasNoFormErrors();
    $record->refresh();
    $shm = $record->photo_shm[0] ?? '';
    $zona = $record->photo_zona[0] ?? '';
    verify(str_starts_with($shm, 'property/shm/') && str_starts_with($zona, 'property/zona/')
        && $private->get($shm) === $bytes && $private->exists($zona)
        && ! $public->exists($shm) && ! $public->exists($zona) && media_url($shm) === '',
        'The shared private upload component exposed or lost fixture media');

    Auth::guard('web')->setUser(User::findOrFail(5));
    verify($request($base.'/photo_shm/0')->getStatusCode() === 403, 'Media role saw a private certificate');
    Auth::guard('web')->setUser(User::findOrFail(4));
    verify($request($base.'/photo_zona/0')->getStatusCode() === 403
        && $request($base.'/photo_zona/download')->getStatusCode() === 403, 'Non-owner saw the private zoning file');
    Auth::guard('web')->setUser(User::findOrFail(3));
    verify($request($base.'/photo_zona/0')->getStatusCode() === 200, 'Owner could not preview zoning file');
    Auth::guard('web')->setUser($admin);
    $preview = $request($base.'/photo_shm/0');
    verify($preview->getStatusCode() === 200 && $preview->headers->get('X-Content-Type-Options') === 'nosniff'
        && str_contains((string) $preview->headers->get('Cache-Control'), 'no-store'), 'Private media response lacked expected status/headers');
    ob_start();
    $preview->sendContent();
    verify(ob_get_clean() === $bytes, 'Private media controller did not stream the exact fixture bytes');

    $zipBody = static function (string $kind, string $entry, string $expected) use ($request, $base): void {
        $download = $request($base.'/'.$kind.'/download');
        verify($download->getStatusCode() === 200 && $download->headers->get('Content-Type') === 'application/zip',
            'Media archive was not available');
        $zip = new ZipArchive;
        verify($zip->open($download->getFile()->getPathname()) === true && $zip->numFiles === 1
            && $zip->getFromName($entry) === $expected && $zip->close(), 'Unexpected fixture ZIP contents');
        ob_start();
        $download->sendContent();
        ob_end_clean();
    };
    $zipBody('photo_shm', 'shm-1.png', $bytes);
    $zipBody('all-media', 'foto-1.png', 'synthetic-public-image');
    verify($request($base.'/photo_zona/1')->getStatusCode() === 404, 'Missing private file index was not rejected');

    return ['guest_redirect', 'non_admin_document_edit_denied', 'shared_upload_private_disk_only', 'private_role_matrix',
        'private_preview_exact_content_and_no_store', 'private_zip_exact_content', 'general_zip_excludes_documents', 'missing_index_404'];
};
