<?php

use Illuminate\Support\Str;

function media_disk_name(string $visibility = 'public'): string
{
    return \App\Support\MediaStorage::diskName($visibility);
}

function media_disk(string $visibility = 'public'): \Illuminate\Filesystem\FilesystemAdapter
{
    return \App\Support\MediaStorage::disk($visibility);
}

function media_url(?string $reference): string
{
    return \App\Support\MediaStorage::url($reference);
}

if (! function_exists('property_thumbnail_url')) {
    function property_thumbnail_url(?string $path, int $width = 800, int $quality = 75): string
    {
        return \App\Support\PropertyImagePreview::url($path, $width, $quality);
    }
}

if (!function_exists('property_image_url')) {
    /**
     * Resolve a property image path to a public URL.
     *
     * Accepts:
     *   - absolute URLs (http/https): returned as-is (or transformed via CF)
     *   - leading '/' paths: served from APP_URL
     *   - bare keys: served from the configured S3 disk
     *
     * Optional Cloudflare Image Resizing: only used when CF_IMAGE_RESIZE=true
     * AND the zone has Image Resizing enabled (paid CF feature). Defaults off
     * so images don't 404 on zones without it.
     */
    function property_image_url(?string $path, int $width = 800, int $quality = 75, string $fit = 'cover'): string
    {
        if (empty($path)) {
            return '';
        }

        if (str_starts_with($path, '/')) {
            $absolute = url($path);
        } elseif (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $absolute = media_url($path);
        } else {
            $absolute = media_url($path);
        }

        if (! filter_var(env('CF_IMAGE_RESIZE', false), FILTER_VALIDATE_BOOLEAN)) {
            return $absolute;
        }

        $base = rtrim((string) config('app.url'), '/');
        // `cover` crops to fill the requested box; `contain` scales the whole
        // image inside it. The primary-image pickers ask for contain, because
        // CSS object-fit cannot undo a crop the CDN already applied.
        $params = sprintf('width=%d,quality=%d,format=auto,fit=%s', $width, $quality, $fit);

        return $base . '/cdn-cgi/image/' . $params . '/' . $absolute;
    }
}


if (!function_exists('format_price')) {
    /**
     * Format price with currency symbol and thousand separator
     */
    function format_price($price, $decimals = 0, $currency = '$')
    {
        return $currency . number_format($price, $decimals);
    }
}

if (!function_exists('get_property_type_icon')) {
    /**
     * Get Font Awesome icon for property type
     */
    function get_property_type_icon($type)
    {
        $icons = [
            'villa' => 'home',
            'apartment' => 'building',
            'land' => 'mountain',
            'commercial' => 'store',
            'hotel' => 'hotel',
            'house' => 'home',
            'condo' => 'building',
            'townhouse' => 'home',
        ];

        return $icons[strtolower($type)] ?? 'home';
    }
}

if (!function_exists('get_property_status_badge')) {
    /**
     * Get HTML badge for property status
     */
    function get_property_status_badge($status)
    {
        $classes = [
            'sale' => 'bg-green-100 text-green-800',
            'sold' => 'bg-red-100 text-red-800',
            'rent' => 'bg-blue-100 text-blue-800',
            'pending' => 'bg-yellow-100 text-yellow-800',
            'sale_pending' => 'bg-purple-100 text-purple-800',
        ][$status] ?? 'bg-gray-100 text-gray-800';

        $labels = [
            'sale' => 'For Sale',
            'sold' => 'Sold',
            'rent' => 'For Rent',
            'pending' => 'Pending',
            'sale_pending' => 'Sale Pending',
        ];

        $label = $labels[$status] ?? ucfirst($status);

        return "<span class='px-2 py-1 text-xs font-medium rounded-full {$classes}'>{$label}</span>";
    }
}

if (!function_exists('format_price_idr')) {
    /**
     * Format price in Indonesian format (Ribu, Juta, Miliar)
     */
    function format_price_idr($price)
    {
        if ($price === null) {
            return '-';
        }
        
        if ($price >= 1000000000) {
            $value = $price / 1000000000;
            $formatted = number_format($value, 2, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Miliar';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000000) {
            $value = $price / 1000000;
            $formatted = number_format($value, 2, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Juta';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000) {
            $value = $price / 1000;
            $formatted = number_format($value, 2, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Ribu';
            return str_replace(',00', '', $formatted);
        }
        
        return 'Rp ' . number_format($price, 0, ',', '.');
    }
}

if (!function_exists('format_number')) {
    /**
     * Format number and remove trailing zeros after decimal point
     */
    function format_number($number, $decimals = 2)
    {
        if ($number === null || $number === '') {
            return '-';
        }
        
        // Format with decimals
        $formatted = number_format($number, $decimals, ',', '.');
        
        // Remove trailing zeros after comma
        $formatted = rtrim($formatted, '0');
        $formatted = rtrim($formatted, ',');
        
        return $formatted;
    }
}

if (!function_exists('get_property_features')) {
    /**
     * Get formatted property features
     */
    function get_property_features($property)
    {
        $features = [];

        if ($property->bedrooms) {
            $features[] = [
                'icon' => 'bed',
                'label' => $property->bedrooms . ' ' . Str::plural('Bed', $property->bedrooms),
            ];
        }

        if ($property->bathrooms) {
            $features[] = [
                'icon' => 'bath',
                'label' => $property->bathrooms . ' ' . Str::plural('Bath', $property->bathrooms),
            ];
        }

        if ($property->area) {
            $features[] = [
                'icon' => 'ruler-combined',
                'label' => number_format($property->area) . ' m²',
            ];
        }

        if ($property->garage) {
            $features[] = [
                'icon' => 'warehouse',
                'label' => $property->garage . ' ' . Str::plural('Garage', $property->garage),
            ];
        }

        return $features;
    }
}

if (! function_exists('categories_with_aggregate_counts')) {
    /**
     * Return all property categories with aggregated published-property
     * counts that include descendants.
     */
    function categories_with_aggregate_counts(): \Illuminate\Support\Collection
    {
        $all = \App\Models\PropertyCategory::query()
            ->select('id', 'name', 'parent_id', 'full_path')
            ->orderBy('name')
            ->get();

        if ($all->isEmpty()) {
            return collect();
        }

        $direct = \App\Models\Property::query()
            ->select('category_id')
            ->selectRaw('COUNT(*) as cnt')
            ->where('status', 'Published')
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->pluck('cnt', 'category_id');

        $childrenByParent = [];
        $byId = [];
        foreach ($all as $row) {
            $byId[$row->id] = $row;
            $childrenByParent[$row->parent_id ?? 0][] = $row->id;
        }

        $cache = [];
        $aggregateFor = function (int $id) use (&$aggregateFor, &$cache, $childrenByParent, $direct): int {
            if (isset($cache[$id])) {
                return $cache[$id];
            }
            $sum = (int) ($direct[$id] ?? 0);
            foreach ($childrenByParent[$id] ?? [] as $childId) {
                $sum += $aggregateFor($childId);
            }
            return $cache[$id] = $sum;
        };

        $result = collect();
        foreach ($all as $cat) {
            $count = $aggregateFor($cat->id);
            if ($count <= 0) {
                continue;
            }
            $result->push([
                'id' => $cat->id,
                'name' => $cat->full_path ?? $cat->name,
                'count' => $count,
            ]);
        }
        return $result;
    }
}
