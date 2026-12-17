<?php

namespace App\Http\Controllers;

use App\Models\Auction;
use App\Services\Lelang\LelangContact;
use App\Services\Lelang\LelangPublicLot;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The landing surface for the lots we post to social media every day.
 *
 * Everything the view can reach comes from LelangPublicLot, so the disclosure
 * rules are enforced by the shape of the data rather than by discipline in
 * Blade — there is no seller_phone property to render by accident.
 */
class LelangPublicController extends Controller
{
    /** Lot state turns over daily, so half PropertyController's 600. */
    private const CACHE_TTL = 300;

    private const PER_PAGE = 12;

    /**
     * The browsable list. Active lots only: an ended lot keeps its own page so
     * links from old social posts stay alive, but listing it would be offering
     * something nobody can bid on.
     */
    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'kota', 'category', 'max_price', 'sort']);

        $query = Auction::query()
            ->where('status', Auction::STATUS_ACTIVE)
            ->where('harga_limit', '>', 0);

        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)->orWhere('alamat', 'like', $term);
            });
        }

        if (filled($filters['kota'] ?? null)) {
            $query->where('kota', $filters['kota']);
        }

        if (filled($filters['category'] ?? null)) {
            $query->where('category', $filters['category']);
        }

        if (is_numeric($filters['max_price'] ?? null)) {
            $query->where('harga_limit', '<=', (int) $filters['max_price']);
        }

        match ($filters['sort'] ?? null) {
            'termurah' => $query->orderBy('harga_limit'),
            'termahal' => $query->orderByDesc('harga_limit'),
            'terluas' => $query->orderByDesc('luas'),
            // Soonest deadline first, matching how AuctionSelector orders lots
            // for posting: least time left to act is most worth surfacing.
            // NULLs last, so a lot with no date does not lead the page.
            default => $query
                ->orderByRaw('batas_akhir_penawaran IS NULL')
                ->orderBy('batas_akhir_penawaran'),
        };

        // The page comes from the request rather than Paginator's ambient
        // resolver, which Livewire reassigns to read its own component state
        // (SupportPagination.php:80). Nothing on this route renders a Livewire
        // component, so there is no reason to let that global decide our page.
        $lots = $query
            ->paginate(
                perPage: self::PER_PAGE,
                page: max(1, (int) $request->query('page', 1)),
            )
            ->withQueryString();
        $lots->setCollection(
            $lots->getCollection()->map(fn (Auction $a) => LelangPublicLot::from($a, photoLimit: 1)),
        );

        return view('lelang.index', [
            'lots' => $lots,
            'filters' => $filters,
            'kotaOptions' => $this->kotaOptions(),
            'categoryOptions' => $this->categoryOptions(),
        ]);
    }

    /**
     * Only kabupaten that actually have a listable lot — an option that returns
     * nothing is worse than no option.
     *
     * @return array<int, string>
     */
    private function kotaOptions(): array
    {
        return Cache::remember('lelang:list:kota', self::CACHE_TTL, fn () => Auction::query()
            ->where('status', Auction::STATUS_ACTIVE)
            ->where('harga_limit', '>', 0)
            ->whereNotNull('kota')
            ->distinct()
            ->orderBy('kota')
            ->pluck('kota')
            ->all());
    }

    /** @return array<int, string> */
    private function categoryOptions(): array
    {
        return Cache::remember('lelang:list:category', self::CACHE_TTL, fn () => Auction::query()
            ->where('status', Auction::STATUS_ACTIVE)
            ->where('harga_limit', '>', 0)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all());
    }

    public function show(Auction $auction): View
    {
        // `ended` keeps its page: social posts are never deleted, so their
        // links have to keep working. `archived` is an admin takedown.
        if ($auction->status === Auction::STATUS_ARCHIVED) {
            throw new NotFoundHttpException;
        }

        // Keying on updated_at means the daily sync, an admin edit, and
        // ExpirePassedAuctions all invalidate this by writing a new key —
        // there is nothing to remember to flush.
        $lot = Cache::remember(
            'lelang:lot:'.$auction->slug.':'.$auction->updated_at?->timestamp,
            self::CACHE_TTL,
            fn () => LelangPublicLot::from($auction),
        );

        return view('lelang.show', [
            'lot' => $lot,
            'whatsappUrl' => $this->whatsappUrl($lot),
        ]);
    }

    private function whatsappUrl(LelangPublicLot $lot): ?string
    {
        return LelangContact::whatsappUrl(sprintf(
            'Halo, saya tertarik dengan lot lelang: %s (%s)',
            $lot->title,
            route('lelang.show', $lot->slug),
        ));
    }
}
