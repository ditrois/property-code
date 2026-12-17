<?php

namespace App\Http\Controllers;

use App\Support\PropertyImagePreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PropertyImagePreviewController extends Controller
{
    public function __invoke(Request $request, int $width, int $quality): RedirectResponse
    {
        $path = $request->query('path');
        abort_unless(is_string($path) && PropertyImagePreview::validPath($path)
            && in_array($width, PropertyImagePreview::WIDTHS, true)
            && in_array($quality, PropertyImagePreview::QUALITIES, true), 404);
        $variant = null;
        try {
            $variant = app(PropertyImagePreview::class)->variant($path, $width, $quality);
        } catch (\Throwable $exception) {
            report($exception);
        }

        // Unsupported/large media or a temporary cache/storage failure must
        // still display the original; never cache a temporary fallback.
        return redirect()->away(media_disk()->url($variant ?? $path))
            ->header('Cache-Control', $variant ? 'public, max-age=604800, immutable' : 'no-store');
    }
}
