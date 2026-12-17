<?php

namespace App\Support;

use App\Models\Property;

final class PropertyPrimaryImage
{
    private const PHOTOS = 'photos';

    private const FLOOR_PLANS = 'photo_denah';

    /**
     * Build HTML option labels for the property form. Existing media uses a
     * path-based value so reordering does not change the selected image. New
     * temporary uploads fall back to their position and are resolved after
     * Filament stores the files.
     *
     * @return array<string, string>
     */
    public static function options(mixed $photos, mixed $floorPlans): array
    {
        $options = [];

        foreach ([self::PHOTOS => $photos, self::FLOOR_PLANS => $floorPlans] as $source => $items) {
            foreach (self::items($items) as $index => $item) {
                $path = self::itemPath($item);
                $key = $path !== null
                    ? self::pathSelection($source, $path)
                    : self::indexSelection($source, $index);

                $options[$key] = self::optionLabel($source, $index, $item, $path);
            }
        }

        return $options;
    }

    public static function hasOptions(mixed $photos, mixed $floorPlans): bool
    {
        return self::items($photos) !== [] || self::items($floorPlans) !== [];
    }

    public static function selectionForPath(?string $primaryImage, mixed $photos, mixed $floorPlans): ?string
    {
        $primaryImage = self::cleanPath($primaryImage);
        if ($primaryImage === null) {
            return null;
        }

        foreach ([self::PHOTOS => $photos, self::FLOOR_PLANS => $floorPlans] as $source => $items) {
            foreach (self::items($items) as $item) {
                if (self::itemPath($item) === $primaryImage) {
                    return self::pathSelection($source, $primaryImage);
                }
            }
        }

        return null;
    }

    /**
     * Replace the form-only selector with the actual media path persisted on
     * the Property model.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applySelection(array $data): array
    {
        if (! array_key_exists('primary_image_selection', $data)) {
            return $data;
        }

        $selection = $data['primary_image_selection'];
        unset($data['primary_image_selection']);

        $data['primary_image'] = self::resolveSelection(
            is_string($selection) ? $selection : null,
            $data[self::PHOTOS] ?? [],
            $data[self::FLOOR_PLANS] ?? [],
        );

        return $data;
    }

    public static function resolveSelection(?string $selection, mixed $photos, mixed $floorPlans): ?string
    {
        if ($selection === null || $selection === '') {
            return null;
        }

        $states = [
            self::PHOTOS => self::items($photos),
            self::FLOOR_PLANS => self::items($floorPlans),
        ];

        if (preg_match('/^path:(photos|photo_denah):(.+)$/', $selection, $matches) === 1) {
            $source = $matches[1];
            $path = self::decodePath($matches[2]);
            if ($path === null) {
                return null;
            }

            foreach ($states[$source] as $item) {
                if (self::itemPath($item) === $path) {
                    return $path;
                }
            }

            return null;
        }

        if (preg_match('/^index:(photos|photo_denah):(\d+)$/', $selection, $matches) === 1) {
            $source = $matches[1];
            $item = $states[$source][(int) $matches[2]] ?? null;

            return self::itemPath($item);
        }

        return null;
    }

    /**
     * The media path behind a `path:` selection key, or null for an `index:` one.
     *
     * The table queue writes `primary_image` directly, because every row there is
     * an existing record with real paths — unlike the form, which also has to
     * cope with freshly uploaded files that have no path yet.
     */
    /**
     * Every choosable image for the picker modal, as plain data.
     *
     * Separate from options(): that builds HTML labels for a <select>, which the
     * modal does not use. A grid of clickable cards needs the parts — path, url,
     * label, filename — so the view can lay them out and highlight the current
     * choice, and so it can be asserted without parsing markup.
     *
     * @return array<int, array{path: string, url: string, label: string, filename: string, source: string}>
     */
    public static function gridItems(Property $property): array
    {
        $items = [];

        foreach ([self::PHOTOS => $property->photos, self::FLOOR_PLANS => $property->photo_denah] as $source => $media) {
            foreach (self::items($media) as $index => $item) {
                $path = self::itemPath($item);

                if ($path === null) {
                    continue;
                }

                $items[] = [
                    'path' => $path,
                    // contain, so a portrait shot letterboxes instead of losing
                    // its top and bottom — the same rule as the inline preview.
                    'url' => property_image_url($path, 640, 75, 'contain'),
                    'label' => ($source === self::PHOTOS ? 'Foto properti' : 'Denah').' '.($index + 1),
                    'filename' => basename((string) (parse_url($path, PHP_URL_PATH) ?: $path)),
                    'source' => $source,
                ];
            }
        }

        return $items;
    }

    public static function pathForSelection(string $selection): ?string
    {
        if (! str_starts_with($selection, 'path:')) {
            return null;
        }

        $parts = explode(':', $selection, 3);

        return isset($parts[2]) ? self::decodePath($parts[2]) : null;
    }

    private static function pathSelection(string $source, string $path): string
    {
        $encoded = rtrim(strtr(base64_encode($path), '+/', '-_'), '=');

        return "path:{$source}:{$encoded}";
    }

    private static function indexSelection(string $source, int $index): string
    {
        return "index:{$source}:{$index}";
    }

    private static function decodePath(string $encoded): ?string
    {
        $padding = strlen($encoded) % 4;
        if ($padding > 0) {
            $encoded .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

        return $decoded === false ? null : self::cleanPath($decoded);
    }

    /** @return array<int, mixed> */
    private static function items(mixed $items): array
    {
        return is_array($items) ? array_values($items) : [];
    }

    private static function itemPath(mixed $item): ?string
    {
        if (is_array($item)) {
            $item = $item['path'] ?? $item[0] ?? null;
        }

        return is_string($item) ? self::cleanPath($item) : null;
    }

    private static function cleanPath(?string $path): ?string
    {
        $path = trim((string) $path);

        return $path === '' ? null : $path;
    }

    private static function optionLabel(string $source, int $index, mixed $item, ?string $path): string
    {
        $sourceLabel = $source === self::PHOTOS ? 'Foto properti' : 'Denah';
        $filename = $path !== null
            ? basename((string) (parse_url($path, PHP_URL_PATH) ?: $path))
            : (is_object($item) && method_exists($item, 'getClientOriginalName')
                ? (string) $item->getClientOriginalName()
                : 'Unggahan baru');

        $previewUrl = null;
        try {
            if ($path !== null) {
                $previewUrl = property_image_url($path, 640, 75, 'contain');
            } elseif (is_object($item) && method_exists($item, 'temporaryUrl')) {
                $previewUrl = $item->temporaryUrl();
            }
        } catch (\Throwable) {
            $previewUrl = null;
        }

        // Full width, whole image, never cropped: the point of choosing a
        // primary image is seeing what you are choosing. object-fit:contain plus
        // a capped height letterboxes a tall portrait shot instead of cutting
        // the top and bottom off it.
        $preview = $previewUrl
            ? '<img src="'.e($previewUrl).'" alt="" style="display:block;width:100%;max-height:280px;object-fit:contain;background:#f3f4f6;border-radius:8px">'
            : '<span style="display:block;width:100%;height:140px;border-radius:8px;background:#e5e7eb"></span>';

        return '<span style="display:block">'
            .$preview
            .'<span style="display:block;margin-top:6px"><strong>'.e($sourceLabel.' '.($index + 1)).'</strong><br><small>'.e($filename).'</small></span>'
            .'</span>';
    }
}
