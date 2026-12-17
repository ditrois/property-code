<?php

declare(strict_types=1);

use App\BuildSafe\Exports\FixtureExportGateway;
use App\BuildSafe\Exports\Rumah123UploadOutbox;
use App\Jobs\GenerateRumah123Export;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use App\Services\Rumah123ExportBuilder;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;

return static function (Closure $request, Connection $db, string $scratch): array {
    $caseGuard = static fn ($disk): bool => $disk->getConfig()['driver'] === 'local'
        && str_starts_with((string) $disk->getConfig()['root'], $scratch.'/');
    $public = Storage::disk('public');
    $private = Storage::disk('fixture-private');
    verify($caseGuard($public) && $caseGuard($private), 'Export proof must use isolated local storage only');
    $demoKey = bin2hex(random_bytes(16));
    config(['fixture-export.fake-key' => $demoKey, 'rumah123.github_token' => $demoKey,
        'rumah123.github_repo' => FixtureExportGateway::REPOSITORY, 'rumah123.portal_account_id' => '900001']);
    $gateway = new FixtureExportGateway;
    app()->instance(FixtureExportGateway::class, $gateway);
    $outbox = app(Rumah123UploadOutbox::class);

    $locality = Location::query()->where('name', 'Synthetic Locality')->sole();
    $db->table('locations')->where('id', $locality->id)->update(['rumah123_code' => null]);
    $house = Property::query()->where('title', 'Synthetic Editor Property Updated')->sole();
    $housePhoto = UploadedFile::fake()->image('house.png', 18, 18);
    $houseBytes = file_get_contents($housePhoto->getRealPath());
    $houseKey = 'property/photos/export-house.PNG';
    $plan = UploadedFile::fake()->image('land.png', 20, 20);
    $landBytes = file_get_contents($plan->getRealPath());
    $planKey = 'property/denah/export-land.PNG';
    $public->put($houseKey, $houseBytes);
    $public->put($planKey, $landBytes);
    $privateMarker = 'SYNTHETIC_PRIVATE_DETAILS_EXCLUDED';
    $db->table('properties')->where('id', $house->id)->update([
        'title' => 'Synthetic Export House', 'location_id' => $locality->id, 'status' => 'Published',
        'luas_tanah' => 144, 'luas_bangunan' => null, 'harga_jual' => 580_000_000, 'harga_per' => 'global',
        'private_details' => $privateMarker, 'photos' => json_encode([$houseKey], JSON_THROW_ON_ERROR),
        'primary_image' => $houseKey,
    ]);
    $landCategory = PropertyCategory::create(['name' => 'Tanah Fixture', 'slug' => 'tanah-fixture']);
    $template = [
        'type' => 'Dijual', 'status' => 'Published', 'location_id' => $locality->id, 'category_id' => $landCategory->id,
        'luas_tanah' => 265, 'harga_jual' => 325_000_000, 'harga_per' => 'are', 'photos' => '[]',
        'photo_denah' => json_encode([$planKey], JSON_THROW_ON_ERROR),
    ];
    $landId = $db->table('properties')->insertGetId($template + ['slug' => 'synthetic-export-land', 'title' => 'Synthetic Export Land']);
    $draftId = $db->table('properties')->insertGetId(array_replace($template, [
        'slug' => 'synthetic-export-draft', 'title' => 'Synthetic Export Draft', 'status' => 'Draft',
    ]));
    $postedId = $db->table('properties')->insertGetId($template + [
        'slug' => 'synthetic-export-posted', 'title' => 'Synthetic Export Posted', 'posted_on_rumah123_at' => now(),
    ]);
    $deliver = static function (?int $propertyId = null): void {
        // Invoke the real worker handler, with only its external adapters projected.
        app()->call([new GenerateRumah123Export(propertyId: $propertyId, requestedByUserId: 1), 'handle']);
    };
    $archives = static fn (): array => $private->allFiles('exports/rumah123');
    $scan = static function (ZipArchive $zip): array {
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);

        return $names;
    };
    $read = static function (string $rawZip, array $fixtures) use ($scratch, $scan, $privateMarker): array {
        $zipFile = tempnam($scratch, 'export-zip-');
        $sheetFile = tempnam($scratch, 'export-xlsx-');
        $archive = new ZipArchive;
        $reader = new Reader;
        try {
            file_put_contents($zipFile, $rawZip);
            verify($archive->open($zipFile) === true, 'Export did not build a readable ZIP');
            $expected = ['mass_upload_template.xlsx', ...array_keys($fixtures)];
            sort($expected);
            verify($scan($archive) === $expected, 'Archive includes unexpected, private, duplicate, or missing members');
            foreach ($fixtures as $entry => $bytes) {
                verify($archive->getFromName($entry) === $bytes, 'Archived photo bytes differ from the synthetic source');
            }
            file_put_contents($sheetFile, $archive->getFromName('mass_upload_template.xlsx'));
            $reader->open($sheetFile);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $rows[$sheet->getName()] = [];
                foreach ($sheet->getRowIterator() as $row) {
                    $values = $row->toArray();
                    verify(! str_contains(json_encode($values, JSON_THROW_ON_ERROR), $privateMarker), 'The worksheet leaked a private field');
                    $rows[$sheet->getName()][] = $values;
                }
            }

            return $rows;
        } finally {
            $reader->close();
            $archive->close();
            unlink($zipFile);
            unlink($sheetFile);
        }
    };

    $deliver($draftId);
    $deliver($postedId);
    $deliver($house->id);
    verify($archives() === [] && $gateway->createCount === 0 && $outbox->summary()['counts'] === ['source_blocked' => 1],
        'Invalid or ineligible sources produced an archive or issue');
    $db->table('properties')->where('id', $house->id)->update(['luas_bangunan' => 96]);
    $before = Property::query()->whereIn('id', [$house->id, $landId, $draftId, $postedId])->orderBy('id')->get()
        ->map(fn (Property $record) => $record->getRawOriginal())->all();
    $gateway->loseNextCreateResponse = true;
    $deliver();
    verify(count($archives()) === 1 && $gateway->createCount === 1 && $outbox->summary()['counts']['unconfirmed'] === 1,
        'Simulated lost response did not leave one durable unconfirmed export');
    $key = $archives()[0];
    verify($private->exists($key) && ! $public->exists($key), 'The export package was stored outside the private fixture disk');
    $rows = $read($private->get($key), [
        'rumah/1/export-house.png' => $houseBytes, 'tanah/1/export-land.png' => $landBytes,
    ]);
    verify(array_keys($rows) === ['rumah', 'tanah'] && count($rows['rumah']) === 2 && count($rows['tanah']) === 2
        && $rows['rumah'][0] === Rumah123ExportBuilder::RUMAH_HEADERS && $rows['tanah'][0] === Rumah123ExportBuilder::TANAH_HEADERS,
        'Unexpected sheet structure or an ineligible item entered the ZIP');
    $houseRow = array_combine($rows['rumah'][0], $rows['rumah'][1]);
    $landRow = array_combine($rows['tanah'][0], $rows['tanah'][1]);
    verify($houseRow['judul iklan'] === 'Synthetic Export House' && $landRow['judul iklan'] === 'Synthetic Export Land'
        && (string) $houseRow['id area'] === '9001' && (int) $houseRow['luas bangunan'] === 96
        && (int) $houseRow['harga'] === 580_000_000 && $landRow['satuan harga'] === '/are'
        && $houseRow['gambar cover utama'] === 'export-house.png' && $landRow['gambar cover utama'] === 'export-land.png'
        && $houseRow['Status'] === 'Tayang' && $landRow['Status'] === 'Tayang'
        && $houseRow['aktivasi premier'] === 'No' && $houseRow['aktivasi featured'] === 'No'
        && $landRow['aktivasi premier'] === 'No' && $landRow['aktivasi featured'] === 'No',
        'Unexpected workbook values, cover names or paid add-on settings');

    $gateway->hideIssues = true;
    $deliver();
    verify($archives() === [$key] && $gateway->createCount === 1 && $outbox->summary()['counts']['unconfirmed'] === 1,
        'An invisible receipt caused an archive or issue retry');
    $gateway->hideIssues = false;
    $deliver();
    $deliver();
    verify($archives() === [$key] && $gateway->createCount === 1 && $gateway->commentCount === 0
        && $outbox->summary()['counts']['confirmed'] === 1 && $outbox->summary()['bindings'] === 2,
        'Recovered issue was not reconciled exactly once across both exported listings');

    $download = '/properties/'.$house->slug.'/rumah123-export/download';
    Auth::guard('web')->setUser(User::findOrFail(2));
    verify($request($download)->getStatusCode() === 403, 'Non-admin direct download should be forbidden');
    Auth::guard('web')->setUser(User::findOrFail(1));
    $response = $request($download);
    verify($response->getStatusCode() === 200 && $response->headers->get('content-type') === 'application/zip'
        && str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'Admin direct download lost safe headers');
    ob_start();
    $response->sendContent();
    $body = ob_get_clean();
    $single = $read($body, ['rumah/1/export-house.png' => $houseBytes]);
    verify(count($single['rumah']) === 2 && count($single['tanah']) === 1 && $archives() === [$key]
        && $gateway->createCount === 1 && $gateway->commentCount === 0, 'Direct download was not an isolated, single-listing download');
    $after = Property::query()->whereIn('id', [$house->id, $landId, $draftId, $postedId])->orderBy('id')->get()
        ->map(fn (Property $record) => $record->getRawOriginal())->all();
    verify($before === $after && glob($scratch.'/storage/app/rumah123-*') === [], 'Export mutated source listings or left work files');

    $db->table('properties')->where('id', $house->id)->update(['harga_jual' => 590_000_000]);
    $deliver();
    $deliver();
    verify(count($archives()) === 2 && $gateway->createCount === 1 && $gateway->commentCount === 1
        && count($gateway->comments[1]) === 1 && $outbox->summary()['counts']['confirmed'] === 2,
        'Changed price did not produce exactly one new ZIP and one comment on the existing fake issue');

    return ['eligibility_filters_and_missing_building_area', 'local_private_zip_house_and_land', 'byte_exact_public_images_or_floor_plan',
        'real_workbook_values_and_no_paid_addons', 'durable_intent_reconciles_without_duplicate', 'admin_read_only_direct_zip',
        'unchanged_listings_and_clean_scratch', 'material_change_updates_same_fake_issue'];
};
