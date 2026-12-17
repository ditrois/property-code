<?php

namespace App\Services\Lelang;

use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\BufferPost;
use Illuminate\Database\Eloquent\Builder;

/**
 * Picks the auction lot a Buffer account should post next.
 *
 * New lots are exhausted by location before any repost is allowed:
 * Gianyar, Denpasar, Badung, then every other location. Within one location the
 * soonest bidding deadline goes first, because that is the thing running out.
 *
 * Eligibility hangs on `batas_akhir_penawaran` (when bidding closes), never on
 * `tanggal_lelang` (when it opens). A lot whose bidding has opened is live, not
 * expired.
 */
class AuctionSelector
{
    /**
     * How long before an account may repeat a lot, after every eligible active
     * lot has already been posted by that account at least once.
     */
    private const REPOST_COOLDOWN_DAYS = 7;

    /**
     * Buffer needs a full seven-day promotion window. Never select a lot whose
     * bidding deadline is unknown or less than seven days away.
     */
    private const MINIMUM_BIDDING_WINDOW_DAYS = 7;

    public function pick(BufferAccount $account): ?Auction
    {
        // Phase one: finish the whole never-posted inventory. This prevents an
        // older Gianyar post becoming eligible after seven days and starving
        // unposted Denpasar/Badung/other lots forever.
        $unposted = $this->orderedEligibleQuery()
            ->whereNotIn('id', $this->everPostedBy($account));

        $auction = $unposted->cursor()->first(fn (Auction $lot) => $lot->canBePostedToSocialMedia());
        if ($auction) {
            return $auction;
        }

        // Phase two: every eligible lot has been posted at least once by this
        // account, so normal seven-day repost rotation may resume.
        $repost = $this->orderedEligibleQuery()
            ->whereNotIn('id', $this->recentlyPostedBy($account));

        return $repost->cursor()->first(fn (Auction $lot) => $lot->canBePostedToSocialMedia());
    }

    /**
     * Number of distinct lots this account can safely consume right now.
     *
     * The daily slot planner uses this to avoid scheduling more Lelang jobs
     * than the account can satisfy without breaking the seven-day cooldown.
     */
    public function availableCountFor(BufferAccount $account): int
    {
        return $this->eligibleQuery()
            ->whereNotIn('id', $this->recentlyPostedBy($account))
            ->cursor()->filter(fn (Auction $lot) => $lot->canBePostedToSocialMedia())->count();
    }

    /**
     * Why nothing was selectable, counted per rule.
     *
     * Exists because "no eligible lot" sent someone hunting through the wrong
     * field: the rules span photos, the bidding deadline AND the auction date,
     * so a message naming only some of them is worse than none. Buckets overlap
     * — a lot can fail several rules — which is fine for pointing at the fix.
     *
     * @return array{active: int, posting_disabled: int, over_limit: int, no_photos: int, no_deadline: int, deadline_too_soon: int, deadline_passed: int}
     */
    public function ineligibilityBreakdown(): array
    {
        $active = fn (): Builder => Auction::query()->where('status', Auction::STATUS_ACTIVE);

        return [
            'active' => $active()->count(),
            'posting_disabled' => $active()->where('social_posting_enabled', false)->count(),
            'unverified' => $active()->where('social_review_status', '!=', 'approved')->count(),
            'over_limit' => $active()->where('harga_limit', '>', Auction::MAX_POSTABLE_LIMIT)->count(),
            'no_photos' => $active()
                ->where(fn (Builder $query) => $query
                    ->whereNull('photos')
                    ->orWhereJsonLength('photos', 0))
                ->count(),
            'no_deadline' => $active()->whereNull('batas_akhir_penawaran')->count(),
            'deadline_too_soon' => $active()
                ->whereNotNull('batas_akhir_penawaran')
                ->where('batas_akhir_penawaran', '<', now()->addDays(self::MINIMUM_BIDDING_WINDOW_DAYS))
                ->count(),
            'deadline_passed' => $active()
                ->whereNotNull('batas_akhir_penawaran')
                ->where('batas_akhir_penawaran', '<', now())
                ->count(),
        ];
    }

    /**
     * The breakdown as one sentence an admin can act on.
     */
    public function reasonNoneEligible(): string
    {
        $counts = $this->ineligibilityBreakdown();

        if ($counts['active'] === 0) {
            return 'Tidak ada lot lelang berstatus Aktif sama sekali.';
        }

        $parts = array_filter([
            $counts['unverified'] > 0 ? "{$counts['unverified']} belum disetujui admin atau diblokir" : null,
            $counts['posting_disabled'] > 0 ? "{$counts['posting_disabled']} posting sosialnya dinonaktifkan" : null,
            $counts['over_limit'] > 0 ? "{$counts['over_limit']} harga limitnya di atas Rp300 juta" : null,
            $counts['no_photos'] > 0 ? "{$counts['no_photos']} tanpa foto" : null,
            $counts['no_deadline'] > 0 ? "{$counts['no_deadline']} tanpa batas akhir penawaran" : null,
            $counts['deadline_too_soon'] > 0
                ? "{$counts['deadline_too_soon']} batas akhir penawarannya kurang dari ".self::MINIMUM_BIDDING_WINDOW_DAYS.' hari lagi'
                : null,
            $counts['deadline_passed'] > 0 ? "{$counts['deadline_passed']} batas akhir penawarannya sudah lewat" : null,
        ]);

        $detail = $parts === []
            ? 'semuanya sudah pernah diposting akun ini dalam '.self::REPOST_COOLDOWN_DAYS.' hari terakhir'
            : implode(', ', $parts);

        return "Tidak ada lot yang memenuhi syarat. Dari {$counts['active']} lot aktif: {$detail}. "
            .'Syaratnya: punya foto dan batas akhir penawaran minimal '
            .self::MINIMUM_BIDDING_WINDOW_DAYS.' hari lagi. '
            .'Tanggal lelang tidak dipakai sebagai syarat — itu tanggal penawaran dibuka, '
            .'dan lot yang sudah dibuka justru yang paling layak dipromosikan.';
    }

    /**
     * Public so every surface that offers a lot applies one rule rather than
     * inventing its own criteria. The Facebook Marketplace planner reuses it
     * verbatim — a listing that closes in three days is no safer to publish there
     * than on a reel — and the test-post picker uses it to mark which lots sit
     * outside the rotation.
     *
     * Deliberately NOT filtered on `tanggal_lelang`. Verified against production:
     * that column is the date bidding OPENS, and all 163 live lots had it in the
     * past — precisely when a lot is worth advertising. Their deadlines sat a
     * median of 30 days later and never earlier, so treating the open date as an
     * expiry excluded the entire live inventory.
     */
    public function eligibleQuery(): Builder
    {
        return $this->researchQuery()
            ->where('social_review_status', 'approved')
            ->whereNotNull('social_reviewed_by')
            ->whereNotNull('social_reviewed_at')
            ->whereNotNull('social_review_fingerprint');
    }

    /** Research may be completed before posting approval; never hide pending lots from that task. */
    public function orderedResearchQuery(): Builder
    {
        $query = $this->researchQuery();
        $this->applyPriorityOrdering($query);

        return $query;
    }

    private function researchQuery(): Builder
    {
        return Auction::query()
            ->where('status', Auction::STATUS_ACTIVE)
            // Defense in depth: the model archives these on save, while this
            // protects every publishing surface from legacy or raw SQL rows.
            ->where('harga_limit', '<=', Auction::MAX_POSTABLE_LIMIT)
            // This local admin switch is the single source of truth for every
            // publishing surface: Buffer, test posts, and FB Marketplace.
            ->where('social_posting_enabled', true)
            // No photos means no reel. Better to skip the lot than post a blank.
            ->whereNotNull('photos')
            // Compare the JSON array length rather than its serialized text.
            // MySQL JSON values do not reliably compare equal to the string
            // literal "[]", which let empty-photo lots reach video generation.
            ->whereJsonLength('photos', '>', 0)
            // A missing or near deadline is not safe to advertise: viewers must
            // always have at least seven complete days left to submit a bid.
            ->whereNotNull('batas_akhir_penawaran')
            ->where(
                'batas_akhir_penawaran',
                '>=',
                now()->addDays(self::MINIMUM_BIDDING_WINDOW_DAYS),
            );
    }

    /**
     * Eligible lots in the exact order every publishing surface must consume:
     * Gianyar, Denpasar, Badung, then other locations; soonest deadline first
     * inside each bucket. Keeping this public prevents Marketplace from silently
     * replacing the Buffer rotation with its own order.
     */
    public function orderedEligibleQuery(): Builder
    {
        $query = $this->eligibleQuery();
        $this->applyPriorityOrdering($query);

        return $query;
    }

    private function applyPriorityOrdering(Builder $query): void
    {
        $query
            ->orderByRaw(
                <<<'SQL'
                    CASE
                        WHEN UPPER(COALESCE(kota, '')) LIKE '%GIANYAR%' THEN 0
                        WHEN UPPER(COALESCE(kota, '')) LIKE '%DENPASAR%' THEN 1
                        WHEN UPPER(COALESCE(kota, '')) LIKE '%BADUNG%' THEN 2
                        ELSE 3
                    END
                SQL
            )
            // Soonest bidding deadline first inside a location bucket: that is
            // what actually runs out. The open date does not change how urgent a
            // lot is, and every eligible lot has a deadline by definition.
            ->orderBy('batas_akhir_penawaran')
            ->orderBy('id');
    }

    /**
     * @return array<int, int>
     */
    private function everPostedBy(BufferAccount $account): array
    {
        return BufferPost::query()
            ->where('buffer_account_id', $account->id)
            ->whereNotNull('auction_id')
            ->where('status', BufferPost::STATUS_POSTED)
            ->pluck('auction_id')
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function recentlyPostedBy(BufferAccount $account): array
    {
        return BufferPost::query()
            ->where('buffer_account_id', $account->id)
            ->whereNotNull('auction_id')
            ->where('status', BufferPost::STATUS_POSTED)
            ->where('posted_at', '>=', now()->subDays(self::REPOST_COOLDOWN_DAYS))
            ->pluck('auction_id')
            ->all();
    }
}
