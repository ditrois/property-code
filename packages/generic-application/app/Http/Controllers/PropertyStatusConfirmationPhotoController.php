<?php

namespace App\Http\Controllers;

use App\Models\PropertyStatusConfirmation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyStatusConfirmationPhotoController extends Controller
{
    public function __invoke(Request $request, PropertyStatusConfirmation $confirmation, int $photo): StreamedResponse
    {
        abort_unless(PropertyStatusConfirmation::query()
            ->visibleTo($request->user())
            ->whereKey($confirmation->id)->exists(), 403);

        $path = $confirmation->photos[$photo] ?? null;
        abort_unless(is_string($path) && media_disk('private')->exists($path), 404);

        return media_disk('private')->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
