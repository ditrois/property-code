<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\User;
use App\Support\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class PropertyMediaDownloadController extends Controller
{
    public const PRIVATE_PREFIXES = [
        'photo_shm' => 'property/shm/',
        'photo_zona' => 'property/zona/',
    ];

    /**
     * Media columns a single download category bundles, plus the filename
     * prefix used for each file inside the zip. Keys are the category slugs
     * accepted by the route ({category}).
     */
    public const CATEGORIES = [
        'photos' => ['photos'],
        'video' => ['video'],
        'photo_denah' => ['photo_denah'],
        'photo_shm' => ['photo_shm'],
        'photo_zona' => ['photo_zona'],
        // "Semua Media" — combine the freely-visible foto + video columns.
        'all-media' => ['photos', 'video'],
    ];

    private const COLUMN_PREFIX = [
        'photos' => 'foto',
        'video' => 'video',
        'photo_denah' => 'denah',
        'photo_shm' => 'shm',
        'photo_zona' => 'zona',
    ];

    private const ALLOWED_ROLES = ['Admin', 'Property Lister', 'Social Media Manager', 'Promotor'];

    public function __invoke(Request $request, Property $property, string $category): BinaryFileResponse
    {
        abort_unless(array_key_exists($category, self::CATEGORIES), 404);

        $user = $request->user();
        abort_unless($user && self::canDownload($property, $category, $user), 403);

        // Resolve every S3 object key in the requested category to a clean,
        // collision-free filename. External URLs (e.g. YouTube links stored in
        // the video column) can't be zipped, so they're skipped.
        $files = [];
        foreach (self::CATEGORIES[$category] as $column) {
            $items = $property->{$column} ?? [];
            if (! is_array($items)) {
                $items = [$items];
            }

            $index = 1;
            foreach ($items as $item) {
                if (empty($item)) {
                    continue;
                }
                $item = MediaStorage::ownedKey((string) $item);
                if ($item === null) {
                    continue;
                }
                $privatePrefix = self::PRIVATE_PREFIXES[$column] ?? null;
                if ($privatePrefix ? ! str_starts_with($item, $privatePrefix) : MediaStorage::isPrivateKey($item)) {
                    continue;
                }

                $path = parse_url($item, PHP_URL_PATH) ?: $item;
                $ext = pathinfo($path, PATHINFO_EXTENSION);
                $name = self::COLUMN_PREFIX[$column] . '-' . $index . ($ext ? '.' . $ext : '');
                $files[$name] = $item;
                $index++;
            }
        }

        abort_if(empty($files), 404);

        $disk = media_disk(isset(self::PRIVATE_PREFIXES[$category]) ? 'private' : 'public');
        $tmpPath = tempnam(sys_get_temp_dir(), 'property-media-');

        $zip = new ZipArchive;
        $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $added = 0;
        foreach ($files as $name => $key) {
            if ($disk->exists($key)) {
                $zip->addFromString($name, $disk->get($key));
                $added++;
            }
        }
        $zip->close();

        if ($added === 0) {
            @unlink($tmpPath);
            abort(404);
        }

        $zipName = Str::slug($property->title ?: 'property') . '-' . $category . '.zip';

        return response()->download($tmpPath, $zipName, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Mirror the per-category visibility rules enforced in PropertyInfolist so
     * a user can never download media a section hides from them:
     *  - SHM documents are hidden from Social Media Managers.
     *  - Zona photos are hidden from Promotors who don't own the property.
     * Foto / video / denah carry no role restriction, so the combined
     * "all-media" bundle is downloadable by every property-facing role.
     */
    public static function canDownload(Property $property, string $category, User $user): bool
    {
        if (! in_array($user->role, self::ALLOWED_ROLES, true)) {
            return false;
        }

        foreach (self::CATEGORIES[$category] ?? [] as $column) {
            if ($column === 'photo_shm' && $user->role === 'Social Media Manager') {
                return false;
            }

            if ($column === 'photo_zona'
                && $user->role === 'Promotor'
                && $property->property_lister_id !== $user->id) {
                return false;
            }
        }

        return true;
    }
}
