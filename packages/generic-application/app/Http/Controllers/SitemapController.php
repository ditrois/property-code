<?php

namespace App\Http\Controllers;

use App\Models\Auction;
use App\Models\Property;
use App\Services\Lelang\LelangPublicLot;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    private const CACHE_TTL = 600;

    public function index(): Response
    {
        $xml = Cache::remember('sitemap:v1', self::CACHE_TTL, function (): string {
            $urls = [];

            $urls[] = [
                'loc' => url('/'),
                'lastmod' => now()->toAtomString(),
                'changefreq' => 'daily',
                'priority' => '1.0',
            ];

            $urls[] = [
                'loc' => url('/properties'),
                'lastmod' => now()->toAtomString(),
                'changefreq' => 'daily',
                'priority' => '0.9',
            ];

            $urls[] = [
                'loc' => url('/lelang'),
                'lastmod' => now()->toAtomString(),
                'changefreq' => 'daily',
                'priority' => '0.9',
            ];

            Property::query()
                ->select('id', 'slug', 'updated_at', 'photos', 'primary_image', 'photo_denah', 'title', 'hide_price')
                ->where('status', 'Published')
                ->orderByDesc('updated_at')
                ->chunk(500, function ($chunk) use (&$urls) {
                    foreach ($chunk as $property) {
                        $entry = [
                            'loc' => route('properties.show', $property->slug ?: $property->id),
                            'lastmod' => optional($property->updated_at)->toAtomString() ?? now()->toAtomString(),
                            'changefreq' => 'weekly',
                            'priority' => '0.8',
                        ];

                        // Primary first: search engines treat the leading image as
                        // the representative one for the page.
                        $photos = $property->galleryImagePaths();
                        if ($photos !== []) {
                            $entry['images'] = collect($photos)
                                ->take(8)
                                ->map(fn ($p) => property_image_url($p, 1600, 80))
                                ->all();
                            $entry['title'] = $property->publicText($property->title);
                        }

                        $urls[] = $entry;
                    }
                });

            // Active lots only. An ended lot keeps an indexable page so links
            // from old social posts still resolve, but a sitemap lists what is
            // current — advertising thousands of closed lots as fresh is noise.
            Auction::query()
                ->where('status', Auction::STATUS_ACTIVE)
                ->where('harga_limit', '>', 0)
                ->orderByDesc('updated_at')
                ->chunk(500, function ($chunk) use (&$urls) {
                    foreach ($chunk as $auction) {
                        $lot = LelangPublicLot::from($auction, photoLimit: 4);

                        $entry = [
                            'loc' => route('lelang.show', $lot->slug),
                            'lastmod' => optional($auction->updated_at)->toAtomString() ?? now()->toAtomString(),
                            // Lots move faster than listings: a deadline passes
                            // and the page changes state without being edited.
                            'changefreq' => 'daily',
                            'priority' => '0.8',
                        ];

                        if ($lot->photos !== []) {
                            $entry['images'] = array_map(
                                fn (string $photo) => property_image_url($photo, 1600, 80),
                                $lot->photos,
                            );
                            $entry['title'] = $lot->title;
                        }

                        $urls[] = $entry;
                    }
                });

            return $this->renderXml($urls);
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    private function renderXml(array $urls): string
    {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        foreach ($urls as $u) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n";
            if (!empty($u['lastmod']))    $xml .= '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
            if (!empty($u['changefreq'])) $xml .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
            if (!empty($u['priority']))   $xml .= '    <priority>' . $u['priority'] . "</priority>\n";

            if (!empty($u['images'])) {
                foreach ($u['images'] as $img) {
                    $xml .= "    <image:image>\n";
                    $xml .= '      <image:loc>' . htmlspecialchars($img, ENT_XML1) . "</image:loc>\n";
                    if (!empty($u['title'])) {
                        $xml .= '      <image:title>' . htmlspecialchars($u['title'], ENT_XML1) . "</image:title>\n";
                    }
                    $xml .= "    </image:image>\n";
                }
            }
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';
        return $xml;
    }
}
