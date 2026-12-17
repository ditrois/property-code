<?php

namespace App\Services\Lelang;

use App\Models\Auction;
use App\Support\AuctionCataloguePresentation;
use App\Support\RupiahAmount;
use Carbon\CarbonInterface;

/**
 * Everything the public may know about a lot, and nothing else.
 *
 * LelangMarketplaceController::present() has been the de facto public
 * projection since the Marketplace planner shipped. This lifts the shared part
 * out so the web page cannot drift from it: `nilai_jaminan`, `admin_notes`,
 * `seller_*` and the internal ids have no property here, so no view can render
 * them by accident.
 *
 * `nilai_jaminan` is the exclusion that matters most — it is a fixed share of
 * the limit price, so publishing both hands anyone the arithmetic.
 *
 * The page deliberately carries no link to lelang.go.id. The Marketplace
 * endpoint adds `official_url` on top of this object for its own use; the web
 * page never receives it.
 */
final class LelangPublicLot
{
    /**
     * @param  array<int, string>  $locationChain  Most specific level first.
     * @param  array<int, string>  $photos
     */
    private function __construct(
        public readonly string $slug,
        public readonly string $title,
        public readonly array $locationChain,
        public readonly ?string $locationLabel,
        public readonly ?float $luasM2,
        public readonly ?float $luasAre,
        public readonly int $hargaLimit,
        public readonly ?int $hargaLimitPerAre,
        public readonly ?CarbonInterface $publishedDeadline,
        public readonly ?CarbonInterface $tanggalLelang,
        public readonly array $photos,
        public readonly bool $isEnded,
    ) {}

    public static function from(Auction $auction, int $photoLimit = 12): self
    {
        $chain = AuctionCataloguePresentation::locationChain($auction);
        $luas = $auction->luas === null ? null : (float) $auction->luas;

        return new self(
            slug: (string) $auction->slug,
            title: AuctionCataloguePresentation::marketplaceTitle($auction),
            locationChain: $chain,
            locationLabel: $chain[0] ?? null,
            luasM2: $luas,
            luasAre: $luas !== null && $luas > 0 ? $luas / 100 : null,
            hargaLimit: (int) $auction->harga_limit,
            hargaLimitPerAre: $auction->harga_limit_per_are,
            // Never batas_akhir_penawaran: the published deadline sits
            // PUBLISHED_DEADLINE_LEAD_DAYS ahead of the real one on purpose.
            publishedDeadline: AuctionCataloguePresentation::publishedDeadline($auction),
            tanggalLelang: $auction->tanggal_lelang,
            photos: self::usablePhotos($auction, $photoLimit),
            isEnded: $auction->status === Auction::STATUS_ENDED,
        );
    }

    /**
     * Only absolute http(s) URLs survive: the operator uploads by URL, and a
     * relative path would silently produce a listing with no photo. Obvious
     * document filenames are not marketing photos, even when upstream includes
     * them in the gallery. This is a conservative filename guard, not visual
     * verification; operators must still inspect every selected image.
     *
     * @return array<int, string>
     */
    public static function usablePhotos(Auction $auction, int $limit): array
    {
        $photos = is_array($auction->photos) ? $auction->photos : [];
        $usable = [];

        foreach ($photos as $photo) {
            if (! is_string($photo)) {
                continue;
            }

            $photo = trim($photo);

            if ($photo === '' || ! preg_match('#^https?://#i', $photo)) {
                continue;
            }
            $photo = media_url($photo);
            if ($photo === '') {
                continue;
            }

            $filename = rawurldecode(basename((string) parse_url($photo, PHP_URL_PATH)));

            if (preg_match('/(?:^|[^a-z0-9])(?:sertifikat|sertipikat|certificate|ktp|bpkb|stnk)(?:[^a-z0-9]|$)/i', $filename)) {
                continue;
            }

            $usable[$photo] = $photo;
        }

        return array_slice(array_values($usable), 0, $limit);
    }

    public function hasPrice(): bool
    {
        return $this->hargaLimit > 0;
    }

    public function coverPhoto(): ?string
    {
        return $this->photos[0] ?? null;
    }

    /** "Rp 1,5 miliar", or a plain statement when the lot has no published limit. */
    public function hargaLimitLabel(): string
    {
        return $this->hasPrice()
            ? RupiahAmount::compact((float) $this->hargaLimit)
            : 'Harga limit belum diumumkan';
    }

    public function hargaLimitPerAreLabel(): ?string
    {
        return $this->hargaLimitPerAre === null
            ? null
            : RupiahAmount::compact((float) $this->hargaLimitPerAre).'/are';
    }

    /** "10 are", trailing zeros trimmed. */
    public function luasAreLabel(): ?string
    {
        if ($this->luasAre === null) {
            return null;
        }

        return rtrim(rtrim(number_format($this->luasAre, 2, ',', '.'), '0'), ',').' are';
    }
}
