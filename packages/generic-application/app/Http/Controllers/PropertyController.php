<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PropertyController extends Controller
{
    private const PLACEHOLDER_IMAGE = '/'.\App\Support\CatalogueProfile::FALLBACK_ASSET;
    private const FILTER_CACHE_TTL = 600;


    public function index(Request $request)
    {
        $filters = $request->only([
            'search', 'category_id', 'location_id', 'min_price', 'max_price',
            'bedrooms', 'bathrooms', 'min_area', 'max_area', 'floors', 'sort',
            'type',
        ]);

        $query = Property::query()
            ->select([
                'id', 'slug', 'title', 'type', 'photos', 'primary_image', 'photo_denah', 'selling_points',
                'hide_price', 'harga_jual', 'harga_per', 'harga_global', 'luas_tanah',
                'jumlah_kamar', 'jumlah_kamar_mandi', 'jumlah_lantai',
                'category_id', 'location_id', 'status', 'created_at',
            ])
            ->with([
                'location:id,name,parent_id,full_path',
                'category:id,name,parent_id,full_path',
            ])
            ->where('status', 'Published');

        if (! empty($filters['type']) && in_array($filters['type'], ['Dijual', 'Disewakan'], true)) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['search'])) {
            $matchingLocationIds = Location::searchWithParents($filters['search']);
            $query->where(function ($q) use ($filters, $matchingLocationIds) {
                $q->where('title', 'like', '%' . $filters['search'] . '%');
                if (! empty($matchingLocationIds)) {
                    $q->orWhereIn('location_id', $matchingLocationIds);
                }
            });
        }

        if (! empty($filters['category_id'])) {
            $category = PropertyCategory::find($filters['category_id']);
            if ($category) {
                $categoryIds = array_merge([$category->id], $category->getAllChildrenIds());
                $query->whereIn('category_id', $categoryIds);
            }
        }

        if (! empty($filters['location_id'])) {
            $location = Location::find($filters['location_id']);
            if ($location) {
                $locationIds = array_merge([$location->id], $location->getAllChildrenIds());
                $query->whereIn('location_id', $locationIds);
            }
        }

        if (! empty($filters['min_price'])) {
            $query->where('hide_price', false);
            $query->where('harga_jual', '>=', $filters['min_price']);
        }
        if (! empty($filters['max_price'])) {
            $query->where('hide_price', false);
            $query->where('harga_jual', '<=', $filters['max_price']);
        }
        if (! empty($filters['bedrooms'])) {
            $query->where('jumlah_kamar', '=', $filters['bedrooms']);
        }
        if (! empty($filters['bathrooms'])) {
            $query->where('jumlah_kamar_mandi', '=', $filters['bathrooms']);
        }
        if (! empty($filters['min_area'])) {
            $query->where('luas_tanah', '>=', $filters['min_area']);
        }
        if (! empty($filters['max_area'])) {
            $query->where('luas_tanah', '<=', $filters['max_area']);
        }
        if (! empty($filters['floors'])) {
            $query->where('jumlah_lantai', '=', $filters['floors']);
        }

        switch ($filters['sort'] ?? 'rekomendasi') {
            case 'price_low_high':
                $query->orderBy('hide_price')->orderByRaw('CASE WHEN hide_price = 0 THEN harga_global END asc');
                break;
            case 'price_high_low':
                $query->orderBy('hide_price')->orderByRaw('CASE WHEN hide_price = 0 THEN harga_global END desc');
                break;
            case 'name_asc':
                $query->orderBy('title');
                break;
            case 'name_desc':
                $query->orderBy('title', 'desc');
                break;
            case 'newest':
                $query->latest();
                break;
            case 'rekomendasi':
            default:
                // Business priority order: High → Paid Endorse → Medium → Low →
                // unset. Same convention as TugasPostings so staff and public
                // listing agree on what "rekomendasi" means.
                $query->orderByRaw(
                    'CASE priority WHEN ? THEN 1 WHEN ? THEN 2 WHEN ? THEN 3 WHEN ? THEN 4 ELSE 5 END',
                    [
                        Property::PRIORITY_HIGH,
                        Property::PRIORITY_PAID_ENDORSE,
                        Property::PRIORITY_MEDIUM,
                        Property::PRIORITY_LOW,
                    ],
                )->orderByRaw('CASE WHEN hide_price = 0 THEN harga_global END asc');
                break;
        }

        $properties = $query->paginate(12)->withQueryString();
        $properties->getCollection()->transform(function ($property) {
            return [
                'id' => $property->id,
                'slug' => $property->slug,
                'title' => $property->publicText($property->title),
                'description' => $property->selling_points
                    ? implode(', ', array_slice($property->publicTexts($property->selling_points), 0, 3))
                    : '',
                'type' => $property->type,
                ...$property->publicPriceData(),
                'location' => $property->location ? $property->location->full_path : 'Bali',
                'category' => $property->category ? $property->category->full_path : '',
                'image' => $property->coverImagePath() ?? self::PLACEHOLDER_IMAGE,
                'bedrooms' => $property->jumlah_kamar,
                'bathrooms' => $property->jumlah_kamar_mandi,
                'area' => $property->luas_tanah,
                'status' => $property->status,
            ];
        });

        $sidebar = Cache::remember('properties:sidebar:v2', self::FILTER_CACHE_TTL, function () {
            return [
                'categories' => $this->categoriesWithCounts(),
                'locations' => $this->locationsWithCounts(),
            ];
        });

        return view('properties.index', [
            'properties' => $properties,
            'categories' => $sidebar['categories'],
            'locations' => $sidebar['locations'],
            'filters' => $filters,
        ]);
    }

    public function show(string $key)
    {
        $propertyModel = Property::query()
            ->with([
                'category:id,name,parent_id,full_path',
                'location:id,name,parent_id,full_path',
            ])
            ->where('slug', $key)
            ->first();

        // Backwards compatibility: numeric IDs from old links permanently redirect
        // to the slug URL.
        if (! $propertyModel && ctype_digit($key)) {
            $byId = Property::query()->select('id', 'slug')->find((int) $key);
            if ($byId && $byId->slug) {
                return redirect()->route('properties.show', $byId->slug, 301);
            }
        }

        if (! $propertyModel) {
            abort(404);
        }

        $cacheKey = 'property:show:v3:'.Cache::get('properties:price-visibility-version', 'initial').':'.$propertyModel->slug.':'.$propertyModel->updated_at?->getTimestamp();
        $payload = Cache::remember($cacheKey, 300, function () use ($propertyModel) {
            // Public-only payload — staff-only fields (harga_nett, komisi,
            // private_details, note_lokasi, titik_koordinat, photo_shm,
            // link_gmaps, link_gdrive and lister records) intentionally omitted.
            $property = [
                'id' => $propertyModel->id,
                'slug' => $propertyModel->slug,
                'title' => $propertyModel->publicText($propertyModel->title),
                'type' => $propertyModel->type,
                'status' => $propertyModel->status,
                ...$propertyModel->publicPriceData(),
                'area' => $propertyModel->luas_tanah,
                'luas_bangunan' => $propertyModel->luas_bangunan,
                'hadap_ke' => is_array($propertyModel->hadap_ke) ? $propertyModel->hadap_ke : [],
                'bedrooms' => $propertyModel->jumlah_kamar,
                'luas_kamar' => $propertyModel->luas_kamar,
                'bathrooms' => $propertyModel->jumlah_kamar_mandi,
                'floors' => $propertyModel->jumlah_lantai,
                'carport' => $propertyModel->carport,
                'lebar_jalan' => $propertyModel->lebar_jalan,
                'akses_jalan' => $propertyModel->akses_jalan,
                'hook' => $propertyModel->hook,
                'lebar_depan' => $propertyModel->lebar_depan,
                'panjang' => $propertyModel->panjang,
                'daya_listrik' => $propertyModel->daya_listrik,
                'air' => $propertyModel->air,
                'pajak' => $propertyModel->pajak,
                'selling_points' => $propertyModel->publicTexts($propertyModel->selling_points),
                'benefit_tambahan' => $propertyModel->publicTexts($propertyModel->benefit_tambahan),
                'detail_lainnya' => $propertyModel->publicText($propertyModel->detail_lainnya),
                'zona' => $propertyModel->zona,
                // Primary first, so the hero, OG tag and structured data on this page
                // all lead with the same image as the card that linked here.
                'images' => $propertyModel->galleryImagePaths(),
                'photo_denah' => is_array($propertyModel->photo_denah) ? $propertyModel->photo_denah : [],
                'videos' => is_array($propertyModel->video) ? $propertyModel->video : [],
                'location' => $propertyModel->location ? $propertyModel->location->full_path : 'Bali',
                'category' => $propertyModel->category ? $propertyModel->category->full_path : '',
                'status_updated_at' => $propertyModel->status_updated_at,
                'created_at' => $propertyModel->created_at,
            ];

            $similarProperties = Property::query()
                ->select([
                    'id', 'slug', 'title', 'type', 'photos', 'primary_image', 'photo_denah',
                    'hide_price', 'harga_jual', 'harga_per', 'harga_global', 'luas_tanah',
                    'jumlah_kamar', 'jumlah_kamar_mandi', 'category_id', 'location_id',
                ])
                ->with([
                    'location:id,name,parent_id,full_path',
                    'category:id,full_path',
                ])
                ->where('status', 'Published')
                ->where('id', '!=', $propertyModel->id)
                ->where(function ($query) use ($propertyModel) {
                    $query->where('category_id', $propertyModel->category_id)
                          ->orWhere('location_id', $propertyModel->location_id);
                })
                ->limit(3)
                ->get()
                ->map(function (Property $prop) {
                    return [
                        'id' => $prop->id,
                        'slug' => $prop->slug,
                        'title' => $prop->publicText($prop->title),
                        'type' => $prop->type,
                        'category' => $prop->category ? $prop->category->full_path : '',
                        ...$prop->publicPriceData(),
                        'area' => $prop->luas_tanah,
                        'bedrooms' => $prop->jumlah_kamar,
                        'bathrooms' => $prop->jumlah_kamar_mandi,
                        'location' => $prop->location ? $prop->location->full_path : 'Bali',
                        'image' => $prop->coverImagePath() ?? self::PLACEHOLDER_IMAGE,
                    ];
                });

            return [
                'property' => $property,
                'similarProperties' => $similarProperties,
            ];
        });

        return view('properties.show', $payload);
    }

    private function categoriesWithCounts(): \Illuminate\Support\Collection
    {
        return categories_with_aggregate_counts();
    }

    private function locationsWithCounts(): \Illuminate\Support\Collection
    {
        $allLocations = Location::query()
            ->select('id', 'name', 'parent_id', 'full_path')
            ->orderBy('name')
            ->get();

        if ($allLocations->isEmpty()) {
            return collect();
        }

        $directCounts = Property::query()
            ->select('location_id')
            ->selectRaw('COUNT(*) as cnt')
            ->where('status', 'Published')
            ->whereNotNull('location_id')
            ->groupBy('location_id')
            ->pluck('cnt', 'location_id');

        $childrenByParent = [];
        $byId = [];
        foreach ($allLocations as $loc) {
            $byId[$loc->id] = $loc;
            $childrenByParent[$loc->parent_id ?? 0][] = $loc->id;
        }

        $aggregate = [];
        $aggregateFor = function (int $id) use (&$aggregateFor, &$aggregate, $childrenByParent, $directCounts): int {
            if (isset($aggregate[$id])) {
                return $aggregate[$id];
            }
            $sum = (int) ($directCounts[$id] ?? 0);
            foreach ($childrenByParent[$id] ?? [] as $childId) {
                $sum += $aggregateFor($childId);
            }
            return $aggregate[$id] = $sum;
        };

        $result = collect();
        $emit = function (int $id, int $depth) use (&$emit, $byId, $childrenByParent, $aggregateFor, $result) {
            $loc = $byId[$id] ?? null;
            if (! $loc) {
                return;
            }
            $count = $aggregateFor($id);
            if ($count <= 0) {
                return;
            }
            $result->push([
                'id' => $loc->id,
                'name' => $loc->name,
                'count' => $count,
                'depth' => $depth,
            ]);
            foreach ($childrenByParent[$id] ?? [] as $childId) {
                $emit($childId, $depth + 1);
            }
        };

        foreach ($childrenByParent[0] ?? [] as $rootId) {
            $emit($rootId, 0);
        }

        return $result;
    }
}
