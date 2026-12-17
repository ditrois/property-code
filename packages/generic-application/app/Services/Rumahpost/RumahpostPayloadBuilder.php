<?php

namespace App\Services\Rumahpost;

use App\Models\Property;
use App\Models\PropertyCategory;
use App\Services\PublicCaptionSanitizer;

/**
 * Builds the wire object RumahPost's sync endpoint accepts, and decides which
 * properties must be kept out of the request entirely.
 *
 * Every key is written out by hand. Nothing iterates the model's attributes,
 * so a column added to `properties` later cannot appear in a payload by
 * accident — which is the real guard on the never-send list, not RumahPost's
 * promise to ignore those fields.
 *
 * The local rejection pass exists because RumahPost validates `purpose`,
 * `propertyType`, `priceUnit` and `priceIdr` strictly, and parses the whole
 * batch as one array: a single unmapped category would 422 an entire sync.
 * Catching those here turns "the sync broke" into "these three listings need
 * fixing".
 */
class RumahpostPayloadBuilder
{
    /** RumahPost's caps, enforced here so a batch is never rejected for size. */
    private const MAX_TITLE = 200;

    private const MAX_PHOTOS = 20;

    private const MAX_LIST_ITEMS = 10;

    /**
     * Resolved property types by category id — a full sync usually spans only a
     * handful of categories, and each root walk is a query per level.
     *
     * @var array<int, string|null>
     */
    private array $typeMemo = [];

    public function __construct(private readonly RumahpostLocationResolver $locations = new RumahpostLocationResolver) {}

    /**
     * Why this property cannot be sent, or null when it can.
     *
     * These are RumahPost's own four reasons, evaluated at the source so the
     * user sees them per-listing instead of as a failed batch.
     */
    public function rejectionReason(Property $property): ?string
    {
        if ($this->propertyType($property) === null || RumahpostVocabulary::purpose($property->type) === null) {
            return 'UNSUPPORTED_PROPERTY_TYPE';
        }

        if ($this->priceIdr($property) === null) {
            return 'INVALID_PRICE';
        }

        if ($this->locations->resolve($property->location) === null) {
            return 'LOCATION_UNRESOLVED';
        }

        if ($this->photos($property) === []) {
            return 'NO_PHOTOS';
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Property $property): array
    {
        return [
            // Property's own id, stable forever — this is what stops a
            // create-then-update from becoming two listings.
            'sourcePropertyId' => (string) $property->id,
            // Sent verbatim. RumahPost validates both as free-form strings and
            // archives anything that is not "Published", so Expired needs no
            // mapping and no new value on their side.
            'status' => (string) $property->status,
            'priority' => $property->priority,
            'verifiedAt' => $property->verified_at?->toIso8601ZuluString(),
            'updatedAt' => $property->updated_at?->toIso8601ZuluString(),

            'title' => mb_substr((string) $property->title, 0, self::MAX_TITLE),
            'description' => PublicCaptionSanitizer::clean((string) ($property->detail_lainnya ?? '')),
            'purpose' => RumahpostVocabulary::purpose($property->type),
            'propertyType' => $this->propertyType($property),
            'priceIdr' => $this->priceIdr($property),
            'priceUnit' => RumahpostVocabulary::priceUnit($property->harga_per),

            'location' => $this->locations->resolve($property->location),
            'latitude' => $this->coordinate($property->titik_koordinat, 0),
            'longitude' => $this->coordinate($property->titik_koordinat, 1),

            'specs' => [
                'landAreaM2' => $this->integer($property->luas_tanah),
                'buildingAreaM2' => $this->integer($property->luas_bangunan),
                'bedrooms' => $this->integer($property->jumlah_kamar),
                'bathrooms' => $this->integer($property->jumlah_kamar_mandi),
                'floors' => $this->integer($property->jumlah_lantai),
                'carportCapacity' => $this->integer($property->carport),
                // Free-text column here ("2200 VA"), an integer there.
                'electricityVa' => $this->integer($property->daya_listrik),
                'waterSource' => RumahpostVocabulary::waterSource($property->air),
                'facingDirections' => RumahpostVocabulary::facingDirections($property->hadap_ke),
                'roadWidthM' => $this->decimal($property->lebar_jalan),
                'roadAccess' => RumahpostVocabulary::roadAccess($property->akses_jalan),
                'frontageWidthM' => $this->decimal($property->lebar_depan),
                'landLengthM' => $this->decimal($property->panjang),
                'isCorner' => $property->hook === null ? null : (bool) $property->hook,
                'landZone' => RumahpostVocabulary::landZone($property->zona),
                'certificate' => RumahpostVocabulary::certificate($property->shm_not_provided),
            ],

            'sellingPoints' => $this->publicList($property->selling_points),
            'additionalBenefits' => $this->publicList($property->benefit_tambahan),
            'photos' => $this->photos($property),
            'videoUrl' => $this->videoUrl($property),
        ];
    }

    /**
     * The category's own slug wins over its root's, so one specific category
     * can be mapped without disturbing its siblings.
     */
    private function propertyType(Property $property): ?string
    {
        $category = $property->category;

        if ($category === null) {
            return null;
        }

        if (array_key_exists($category->id, $this->typeMemo)) {
            return $this->typeMemo[$category->id];
        }

        return $this->typeMemo[$category->id] = RumahpostVocabulary::propertyType(
            $category->slug,
            $this->rootCategory($category)?->slug,
            RumahpostConfig::propertyTypes(),
        );
    }

    private function rootCategory(PropertyCategory $category): ?PropertyCategory
    {
        $current = $category;
        $guard = 0;

        while ($current->parent_id !== null && $guard++ < 32) {
            $parent = PropertyCategory::query()->find($current->parent_id);
            if ($parent === null) {
                break;
            }
            $current = $parent;
        }

        return $current;
    }

    /**
     * `harga_jual` paired with the translated `priceUnit`, not `harga_global`:
     * RumahPost understands PER_ARE itself, so multiplying here would apply
     * the per-are factor twice.
     */
    private function priceIdr(Property $property): ?int
    {
        $price = (int) round((float) $property->harga_jual);

        return $price > 0 ? $price : null;
    }

    /**
     * @return array<int, array{url: string, sortOrder: int, isCover: bool}>
     */
    private function photos(Property $property): array
    {
        $photos = [];

        foreach ((array) ($property->photos ?? []) as $path) {
            if (! is_string($path) || trim($path) === '') {
                continue;
            }

            $url = $this->absoluteUrl($path);

            // RumahPost requires https, and it downloads each photo once
            // rather than hotlinking, so a URL it cannot fetch is worse than
            // no photo at all.
            if ($url === null || ! str_starts_with($url, 'https://')) {
                continue;
            }

            $photos[] = [
                'url' => $url,
                'sortOrder' => count($photos),
                'isCover' => $photos === [],
            ];

            if (count($photos) >= self::MAX_PHOTOS) {
                break;
            }
        }

        return $photos;
    }

    private function videoUrl(Property $property): ?string
    {
        foreach ((array) ($property->video ?? []) as $path) {
            if (is_string($path) && trim($path) !== '') {
                return $this->absoluteUrl($path);
            }
        }

        return null;
    }

    /**
     * The raw storage URL rather than the CDN-resize form: RumahPost re-fetches
     * a photo only when its URL changes, so a stable URL is what keeps the
     * daily full sync free of bandwidth.
     */
    private function absoluteUrl(string $path): ?string
    {
        $path = trim($path);

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return media_url($path);
        }

        if (str_starts_with($path, '/')) {
            return url($path);
        }

        $url = media_url($path);

        return $url === '' ? null : $url;
    }

    /**
     * Public prose only, through the sanitizer that already strips URLs, phone
     * numbers and internal identifiers before text reaches a public surface.
     *
     * @param  array<int, string>|null  $values
     * @return array<int, string>
     */
    private function publicList(?array $values): array
    {
        $clean = PublicCaptionSanitizer::cleanList(array_values(array_filter(
            array_map(static fn ($value) => is_string($value) ? trim($value) : '', $values ?? []),
            static fn (string $value): bool => $value !== '',
        )));

        return array_slice(array_values($clean), 0, self::MAX_LIST_ITEMS);
    }

    /** `"-8.59, 115.28"` → one side of the pair. */
    private function coordinate(?string $titikKoordinat, int $index): ?float
    {
        if ($titikKoordinat === null || trim($titikKoordinat) === '') {
            return null;
        }

        $parts = array_map('trim', explode(',', $titikKoordinat));

        if (! isset($parts[$index]) || ! is_numeric($parts[$index])) {
            return null;
        }

        $value = (float) $parts[$index];
        $limit = $index === 0 ? 90 : 180;

        // Out of range means the field was mistyped. RumahPost would reject
        // the whole batch on it, so it is dropped rather than sent.
        return abs($value) <= $limit ? $value : null;
    }

    /** RumahPost wants an integer here; this repo stores decimals and strings. */
    private function integer(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! preg_match('/\d/', (string) $value)) {
            return null;
        }

        $number = (int) round((float) filter_var(
            (string) $value,
            FILTER_SANITIZE_NUMBER_FLOAT,
            FILTER_FLAG_ALLOW_FRACTION,
        ));

        return $number >= 0 ? $number : null;
    }

    private function decimal(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $number >= 0 ? $number : null;
    }
}
