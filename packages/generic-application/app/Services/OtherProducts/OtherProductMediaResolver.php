<?php

namespace App\Services\OtherProducts;

use App\Contracts\PublicMediaDefaults;
use App\Models\Property;
use App\Models\PropertyCategory;

/**
 * Resolves the source media for the "Produk Lain" promo reels.
 *
 *   - Jasa Pengukuran Ulang Tanah: borrows photos from a random Published
 *     property in the "Tanah" category tree (which includes "Tanah Kavlingan").
 *     The property is just a photo source — its own details are NOT rendered.
 *   - Jual Patok Tanah BPN: the bundled media in public/products/patok.
 *   - Jasa Kontraktor: exactly ten public images from account JSON.
 *   - Sosmed Kos: a random kos from the account's pasted JSON (the
 *     foto-kost-gianyar.json format), using that kos's public image URLs.
 *   - Jasa Drone: up to two random videos and five random images from pasted
 *     JSON, combined into a generated 60-second reel by PropertyVideoBuilder.
 *   - Master CPNS: one random public image URL from pasted JSON, posted as-is.
 */
class OtherProductMediaResolver
{
    public const JASA_KONTRAKTOR_IMAGE_COUNT = 10;

    /** Public-relative directory holding the Patok BPN photos + video. */
    public const PATOK_DIR = 'products/patok';

    /**
     * Cap on how many images a single Sosmed Kos reel downloads. A kos can ship
     * far more (the foto-kost-gianyar.json has up to 16), but the reel only
     * needs enough variety to fill ~60s; the rest is wasted HTTP. Images are
     * shuffled before slicing so the kept subset differs each generate.
     */
    public const SOSMED_KOS_MAX_IMAGES = 8;

    /** Match the regular property reel's lightweight mixed-media profile. */
    public const JASA_DRONE_MAX_VIDEOS = 2;

    public const JASA_DRONE_MAX_IMAGES = 5;

    private const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp'];

    private const VIDEO_EXT = ['mp4', 'mov', 'm4v', 'avi'];

    /**
     * Pick a random Published property whose category is "Tanah" (or any
     * descendant such as "Tanah Kavlingan") and that actually has photos.
     * Returns null when nothing qualifies.
     */
    public function jasaPengukuranProperty(): ?Property
    {
        $query = Property::query()
            ->where('status', 'Published')
            ->whereNotNull('photos')
            ->where('photos', '!=', '[]');

        $categoryIds = $this->tanahCategoryIds();
        if (! empty($categoryIds)) {
            $query->whereIn('category_id', $categoryIds);
        } else {
            // Fixture/seed-free fallback: match by category name containing
            // "Tanah" or "Kavling" so the feature still works before the
            // PropertyCategory tree is seeded.
            $query->whereHas('category', function ($q) {
                $q->where('name', 'like', '%Tanah%')
                    ->orWhere('name', 'like', '%Kavling%');
            });
        }

        return $query->inRandomOrder()->first();
    }

    /**
     * IDs of the "Tanah" category and all its descendants. Empty array when the
     * tree hasn't been seeded.
     *
     * @return array<int, int>
     */
    public function tanahCategoryIds(): array
    {
        $root = PropertyCategory::query()
            ->where('slug', 'tanah')
            ->orWhere('name', 'Tanah')
            ->first();

        if (! $root) {
            return [];
        }

        return array_merge([$root->id], PropertyCategory::descendantIdsOf($root->id));
    }

    /**
     * Absolute local paths of the Patok BPN media, split into images + videos.
     * Order is NOT guaranteed/meaningful here — the video builder shuffles the
     * combined media plan on every build.
     *
     * @return array{images: array<int, string>, videos: array<int, string>}
     */
    public function patokMedia(): array
    {
        $dir = app(PublicMediaDefaults::class)->patokDirectory();
        $images = [];
        $videos = [];

        if (is_string($dir) && is_dir($dir)) {
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir.DIRECTORY_SEPARATOR.$entry;
                if (! is_file($path)) {
                    continue;
                }
                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                if (in_array($ext, self::IMAGE_EXT, true)) {
                    $images[] = $path;
                } elseif (in_array($ext, self::VIDEO_EXT, true)) {
                    $videos[] = $path;
                }
            }
        }

        sort($images);
        sort($videos);

        return ['images' => $images, 'videos' => $videos];
    }

    /**
     * Parse the Jasa Kontraktor image manifest. The campaign intentionally
     * requires exactly ten distinct public images so an incomplete form value
     * can never silently produce a thin weekly reel. The order is randomized
     * for every generation.
     *
     * Supported shapes: {"images":["https://…", ...]} or a bare URL list.
     *
     * @return array<int, string>
     */
    public function jasaKontraktorImages(?string $json): array
    {
        $decoded = json_decode(trim((string) $json), true);
        if (! is_array($decoded)) {
            return [];
        }

        $images = $this->cleanPublicUrls($decoded['images'] ?? $decoded);
        if (count($images) !== self::JASA_KONTRAKTOR_IMAGE_COUNT) {
            return [];
        }

        shuffle($images);

        return $images;
    }

    /**
     * Parse the operator-pasted Sosmed Kos JSON and pick ONE random kos that
     * actually has images, returning its display name plus a shuffled,
     * capped list of its public image URLs.
     *
     * Accepts the foto-kost-gianyar.json shape:
     *
     *   { "kos": [ { "name": "Dinda Palace", "images": ["https://…", …] }, … ] }
     *
     * …and, defensively, a bare top-level list of the same kos objects. Returns
     * null when the JSON is blank, malformed, or contains no kos with images —
     * callers surface that as a clean "nothing to post" failure rather than
     * letting the video build blow up on an empty source list.
     *
     * @return array{name: string, images: array<int, string>}|null
     */
    public function sosmedKosSelection(?string $json): ?array
    {
        $json = trim((string) $json);
        if ($json === '') {
            return null;
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return null;
        }

        // { "kos": [...] } is the canonical shape; fall back to a bare list.
        $entries = $decoded['kos'] ?? $decoded;
        if (! is_array($entries) || $entries === []) {
            return null;
        }

        // Keep only kos with at least one usable (non-empty string) image URL.
        $candidates = [];
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $images = $this->cleanImageUrls($entry['images'] ?? []);
            if ($images === []) {
                continue;
            }
            $candidates[] = [
                'name' => trim((string) ($entry['name'] ?? '')) ?: 'Kost',
                'images' => $images,
            ];
        }

        if ($candidates === []) {
            return null;
        }

        $picked = $candidates[array_rand($candidates)];

        // Shuffle then cap so a many-photo kos uses a different random subset
        // (and order) each generate.
        $images = $picked['images'];
        shuffle($images);
        $images = array_slice($images, 0, self::SOSMED_KOS_MAX_IMAGES);

        return ['name' => $picked['name'], 'images' => $images];
    }

    /**
     * Pick a shuffled, capped set of Jasa Drone videos and still images from
     * operator-pasted JSON. Keeping only two videos avoids downloading up to
     * ~200 MB of source clips for one queue job; five lightweight stills retain
     * visual variety and match the regular property reel's media limits.
     *
     * Canonical shape: { "videos": [...], "images": [...] }. A bare list of
     * URLs is accepted as the legacy videos-only shape. Only public HTTP(S)
     * URLs are eligible.
     *
     * @return array{videos: array<int, string>, images: array<int, string>}
     */
    public function jasaDroneMediaSelection(?string $json): array
    {
        $json = trim((string) $json);
        if ($json === '') {
            return ['videos' => [], 'images' => []];
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return ['videos' => [], 'images' => []];
        }

        $videos = $decoded['videos'] ?? (array_is_list($decoded) ? $decoded : []);
        $images = $decoded['images'] ?? [];

        $videos = $this->cleanPublicUrls($videos);
        $images = $this->cleanPublicUrls($images);

        shuffle($videos);
        shuffle($images);

        return [
            'videos' => array_slice($videos, 0, self::JASA_DRONE_MAX_VIDEOS),
            'images' => array_slice($images, 0, self::JASA_DRONE_MAX_IMAGES),
        ];
    }

    /**
     * Backward-compatible videos-only accessor used by validation and callers
     * that have not moved to the mixed-media selection yet.
     *
     * @return array<int, string>
     */
    public function jasaDroneSelection(?string $json): array
    {
        return $this->jasaDroneMediaSelection($json)['videos'];
    }

    /**
     * Pick one random Master CPNS image URL from the pasted manifest.
     *
     * Supported shapes include the Cloudflare manifest generated for this
     * product ({"images":[{"public_url":"https://..."}]}), arrays of URL
     * strings under "images" or "links", and a bare list of either shape.
     */
    public function masterCpnsImage(?string $json): ?string
    {
        $json = trim((string) $json);
        if ($json === '') {
            return null;
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return null;
        }

        $entries = $decoded['images'] ?? $decoded['links'] ?? $decoded;
        if (! is_array($entries)) {
            return null;
        }

        $urls = [];
        foreach ($entries as $entry) {
            $url = is_array($entry)
                ? ($entry['public_url'] ?? $entry['url'] ?? null)
                : $entry;

            if (! is_string($url)) {
                continue;
            }

            $url = trim($url);
            if (filter_var($url, FILTER_VALIDATE_URL) === false
                || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                continue;
            }

            $resolved = media_url($url);
            if ($resolved !== '') {
                $urls[] = $resolved;
            }
        }

        $urls = array_values(array_unique($urls));

        return $urls === [] ? null : $urls[array_rand($urls)];
    }

    /**
     * @return array<int, string>
     */
    private function cleanPublicUrls(mixed $urls): array
    {
        if (! is_array($urls)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($url) => is_string($url) ? media_url(trim($url)) : '', $urls),
            fn (string $url) => filter_var($url, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true),
        )));
    }

    /**
     * Backward-compatible single-video accessor used by older callers and
     * stored data validation. New reel generation uses jasaDroneSelection().
     */
    public function jasaDroneVideo(?string $json): ?string
    {
        $videos = $this->jasaDroneSelection($json);

        return $videos[0] ?? null;
    }

    /**
     * Normalise an "images" value into a list of non-empty URL strings.
     *
     * @param  mixed  $images
     * @return array<int, string>
     */
    private function cleanImageUrls($images): array
    {
        if (! is_array($images)) {
            return [];
        }
        $clean = [];
        foreach ($images as $url) {
            if (is_string($url) && trim($url) !== '') {
                $clean[] = trim($url);
            }
        }

        return $clean;
    }
}
