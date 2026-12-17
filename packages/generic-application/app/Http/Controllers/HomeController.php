<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyCategory;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    private const PLACEHOLDER_IMAGE = '/'.\App\Support\CatalogueProfile::FALLBACK_ASSET;
    private const CACHE_TTL = 600;


    public function index()
    {
        $payload = Cache::remember('home:v4', self::CACHE_TTL, function () {
            return [
                'propertyPilihan' => $this->highPriorityFeatured(6),
                'rumahMurah' => $this->cheapestByCategoryName('Rumah', 6),
                'tanahMurah' => $this->cheapestByCategoryName('Tanah', 6),
                'categories' => $this->categoriesWithCounts(),
                'locations' => $this->locationsWithCounts(),
                'publishedCount' => Property::where('status', 'Published')->count(),
            ];
        });

        return view('home', $payload);
    }

    private function highPriorityFeatured(int $limit): \Illuminate\Support\Collection
    {
        return Property::query()
            ->select([
                'id', 'slug', 'title', 'type', 'photos', 'primary_image', 'photo_denah', 'selling_points',
                'hide_price', 'harga_jual', 'harga_per', 'harga_global', 'luas_tanah',
                'jumlah_kamar', 'jumlah_kamar_mandi', 'category_id', 'location_id',
            ])
            ->with([
                'location:id,name,parent_id,full_path',
                'category:id,name,parent_id,full_path',
            ])
            ->where('status', 'Published')
            ->where('priority', Property::PRIORITY_HIGH)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function (Property $property) {
                $hargaGlobal = $property->harga_global;
                return [
                    'id' => $property->id,
                    'slug' => $property->slug,
                    'title' => $property->publicText($property->title),
                    'description' => $property->selling_points
                        ? implode(', ', array_slice($property->publicTexts($property->selling_points), 0, 2))
                        : '',
                    'type' => $property->type,
                    ...$property->publicPriceData(),
                    'harga_global' => $property->hide_price ? null : $hargaGlobal,
                    'location' => $property->location ? $property->location->full_path : 'Bali',
                    'image' => $property->coverImagePath() ?? self::PLACEHOLDER_IMAGE,
                    'bedrooms' => $property->jumlah_kamar,
                    'bathrooms' => $property->jumlah_kamar_mandi,
                    'area' => $property->luas_tanah,
                ];
            });
    }

    private function cheapestByCategoryName(string $needle, int $limit): \Illuminate\Support\Collection
    {
        $rootIds = PropertyCategory::where('name', 'like', '%' . $needle . '%')->pluck('id')->all();
        if (empty($rootIds)) {
            return collect();
        }
        $categoryIds = array_values(array_unique(array_merge(
            $rootIds,
            PropertyCategory::descendantIdsOf($rootIds)
        )));

        return Property::query()
            ->select([
                'id', 'slug', 'title', 'type', 'photos', 'primary_image', 'photo_denah', 'selling_points',
                'hide_price', 'harga_jual', 'harga_per', 'harga_global', 'luas_tanah',
                'jumlah_kamar', 'jumlah_kamar_mandi', 'category_id', 'location_id',
            ])
            ->with([
                'location:id,name,parent_id,full_path',
                'category:id,name,parent_id,full_path',
            ])
            ->where('status', 'Published')
            ->whereIn('category_id', $categoryIds)
            ->where('hide_price', false)
            ->whereNotNull('harga_global')
            ->orderBy('harga_global', 'asc')
            ->limit($limit)
            ->get()
            ->map(function (Property $property) {
                $hargaGlobal = $property->harga_global;
                return [
                    'id' => $property->id,
                    'slug' => $property->slug,
                    'title' => $property->publicText($property->title),
                    'description' => $property->selling_points
                        ? implode(', ', array_slice($property->publicTexts($property->selling_points), 0, 2))
                        : '',
                    'type' => $property->type,
                    ...$property->publicPriceData(),
                    'harga_global' => $property->hide_price ? null : $hargaGlobal,
                    'location' => $property->location ? $property->location->full_path : 'Bali',
                    'image' => $property->coverImagePath() ?? self::PLACEHOLDER_IMAGE,
                    'bedrooms' => $property->jumlah_kamar,
                    'bathrooms' => $property->jumlah_kamar_mandi,
                    'area' => $property->luas_tanah,
                ];
            });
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

        // One grouped query: directly-attached property counts per location_id.
        $directCounts = Property::query()
            ->select('location_id')
            ->selectRaw('COUNT(*) as cnt')
            ->where('status', 'Published')
            ->whereNotNull('location_id')
            ->groupBy('location_id')
            ->pluck('cnt', 'location_id');

        // Build child map.
        $childrenByParent = [];
        $byId = [];
        foreach ($allLocations as $loc) {
            $byId[$loc->id] = $loc;
            $childrenByParent[$loc->parent_id ?? 0][] = $loc->id;
        }

        // Aggregate counts upward (post-order DFS).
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
