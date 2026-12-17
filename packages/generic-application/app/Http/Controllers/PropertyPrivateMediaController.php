<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Support\MediaStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyPrivateMediaController extends Controller
{
    public function __invoke(Request $request, Property $property, string $category, int $photo): StreamedResponse
    {
        $prefix = PropertyMediaDownloadController::PRIVATE_PREFIXES[$category] ?? null;
        abort_unless($prefix, 404);
        abort_unless($request->user() && PropertyMediaDownloadController::canDownload($property, $category, $request->user()), 403);

        // The URL identifies a record and index, never an arbitrary storage path.
        $reference = $property->{$category}[$photo] ?? null;
        $key = is_string($reference) ? MediaStorage::ownedKey($reference) : null;
        abort_unless($key && str_starts_with($key, $prefix) && MediaStorage::isPrivateKey($key), 404);
        $disk = media_disk('private');
        abort_unless($disk->exists($key), 404);

        return $disk->response($key, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
