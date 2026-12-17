<?php

namespace App\Models;

use App\Contracts\CatalogueModelWrites;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Auction extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const STATUS_ARCHIVED = 'archived';

    /** Lots above this limit are kept for records, but never promoted. */
    public const MAX_POSTABLE_LIMIT = 300_000_000;

    public const SOCIAL_MATERIAL_COLUMNS = ['external_id', 'lot_lelang_id', 'unit_kerja_id', 'title', 'category', 'jenis_barang', 'description', 'bukti_kepemilikan', 'province', 'kota', 'kecamatan', 'alamat', 'titik_koordinat', 'link_gmaps', 'luas', 'barangs', 'harga_limit', 'nilai_jaminan', 'photos', 'batas_akhir_penawaran', 'tanggal_lelang', 'status'];

    protected $attributes = ['social_review_status' => 'pending'];

    protected $hidden = ['social_review_status', 'social_reviewed_by', 'social_reviewed_at', 'social_review_reason', 'social_review_fingerprint', 'social_cleanup_status', 'social_cleanup_checked_at', 'social_cleanup_error', 'social_posting_disabled_reason'];

    /**
     * Who owns this row's data. The sync only ever creates, updates or ends rows
     * it owns; a manual row is untouchable by it. Editing a synced lot detaches
     * it (see EditAuction), because a hand correction that upstream overwrites
     * the next night is worse than no correction at all.
     */
    public const SOURCE_UPSTREAM = 'lelang.go.id';

    public const SOURCE_MANUAL = 'manual';

    /**
     * Columns this app owns rather than lelang.go.id — the research from issue
     * #1054, and the flag derived from it.
     *
     * The sync never sends any of them, so an edit confined to this list is not
     * a reason to take a lot over. EditAuction decides detachment by diffing
     * against it: filling in a zoning colour we looked up ourselves must not
     * cost the lot its upstream deadline and status updates.
     *
     * `detail_incomplete` is in the list on purpose. It is derived, so it
     * changes as a side effect of a research-only save, and reading it as
     * upstream-owned would detach the very lot the list exists to keep synced.
     */
    public const LOCAL_COLUMNS = [
        'social_review_status', 'social_reviewed_by', 'social_reviewed_at', 'social_review_reason', 'social_review_fingerprint', 'social_cleanup_status', 'social_cleanup_checked_at', 'social_cleanup_error',
        'titik_koordinat',
        'link_gmaps',
        'zona',
        'lebar_jalan',
        'akses_jalan',
        'hadap_ke',
        'photo_bidang',
        'admin_notes', // Internal notes are not supplied by the upstream inventory.
        'detail_tidak_tersedia',
        'detail_incomplete',
        'social_posting_enabled',
        'social_posting_disabled_reason',
        'social_posting_disabled_at',
    ];

    protected $fillable = [
        'external_id',
        'lot_lelang_id',
        'unit_kerja_id',
        'title',
        'slug',
        'category',
        'province',
        'kota',
        'kecamatan',
        'alamat',
        'titik_koordinat',
        'link_gmaps',
        'zona',
        'lebar_jalan',
        'akses_jalan',
        'hadap_ke',
        'photo_bidang',
        'detail_tidak_tersedia',
        'detail_incomplete',
        'social_posting_enabled',
        'social_posting_disabled_reason',
        'social_posting_disabled_at',
        'harga_limit',
        'nilai_jaminan',
        'tanggal_lelang',
        'batas_akhir_penawaran',
        'kpknl_name',
        'kode_lot',
        'description',
        'seller_name',
        'seller_phone',
        'seller_address',
        'jenis_barang',
        'jenis_objek',
        'bukti_kepemilikan',
        'bukti_kepemilikan_no',
        'bukti_kepemilikan_tgl',
        'luas',
        'barangs',
        'attachments',
        'photos',
        'source',
        'source_payload',
        'status',
        'admin_notes',
        'last_synced_at',
    ];

    protected $casts = [
        'social_reviewed_at' => 'datetime',
        'social_cleanup_checked_at' => 'datetime',
        'photos' => 'array',
        'source_payload' => 'array',
        'barangs' => 'array',
        'attachments' => 'array',
        'tanggal_lelang' => 'datetime',
        'batas_akhir_penawaran' => 'datetime',
        'bukti_kepemilikan_tgl' => 'date',
        'last_synced_at' => 'datetime',
        'harga_limit' => 'integer',
        'nilai_jaminan' => 'integer',
        'luas' => 'decimal:2',
        'photo_bidang' => 'array',
        'detail_tidak_tersedia' => 'array',
        'lebar_jalan' => 'decimal:2',
        'detail_incomplete' => 'boolean',
        'social_posting_enabled' => 'boolean',
        'social_posting_disabled_at' => 'datetime',
    ];

    public function getDetailUrlAttribute(): ?string
    {
        if (! $this->lot_lelang_id || ! $this->unit_kerja_id) {
            return null;
        }

        return sprintf(
            'https://lelang.go.id/kpknl/%s/detail-auction/%s',
            $this->unit_kerja_id,
            $this->lot_lelang_id,
        );
    }

    public function bufferPosts(): HasMany
    {
        return $this->hasMany(BufferPost::class);
    }

    public function getCoverPhotoAttribute(): ?string
    {
        $photos = $this->photos ?? [];

        return is_array($photos) && isset($photos[0]) ? $photos[0] : null;
    }

    protected static function booted(): void
    {
        if (app()->bound(CatalogueModelWrites::class)) {
            app(CatalogueModelWrites::class)->registerAuctionHooks();
        }
    }

    public function canBePostedToSocialMedia(): bool
    {
        return ! $this->trashed() && $this->status === self::STATUS_ACTIVE
            && $this->social_posting_enabled
            && $this->hasSocialApproval()
            && (int) $this->harga_limit <= self::MAX_POSTABLE_LIMIT;
    }

    public function socialPostingBlockReason(): string
    {
        if ((int) $this->harga_limit > self::MAX_POSTABLE_LIMIT) {
            return 'Harga limit lot di atas Rp300 juta.';
        }

        if (! $this->social_posting_enabled) {
            return 'Posting sosial untuk lot ini telah dinonaktifkan.';
        }

        if (! $this->hasSocialApproval()) {
            return 'Lot belum memiliki persetujuan admin yang berlaku untuk posting sosial.';
        }

        return 'Lot lelang tidak berstatus aktif.';
    }

    public function hasSocialApproval(): bool
    {
        return $this->social_review_status === 'approved' && filled($this->social_reviewed_by)
            && filled($this->social_reviewed_at) && filled($this->social_review_fingerprint)
            && hash_equals($this->social_review_fingerprint, $this->socialApprovalFingerprint());
    }

    public function socialApprovalFingerprint(): string
    {
        $values = $this->exists && array_diff(self::SOCIAL_MATERIAL_COLUMNS, array_keys($this->getAttributes())) !== []
            ? (self::find($this->id)?->getAttributes() ?? []) : [];
        $values = array_replace($values, $this->getAttributes());
        $canonical = [];
        foreach (self::SOCIAL_MATERIAL_COLUMNS as $field) {
            $value = $values[$field] ?? null;
            if (in_array($field, ['photos', 'barangs'], true)) {
                $value = is_string($value) ? json_decode($value, true) : $value;
            } elseif (in_array($field, ['harga_limit', 'nilai_jaminan', 'luas'], true)) {
                $value = $value === null ? null : (string) (float) $value;
            }
            $canonical[$field] = self::canonicalReviewValue($value);
        }

        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function canonicalReviewValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonicalReviewValue(...), $value);
    }

    public function socialReviews(): HasMany
    {
        return $this->hasMany(AuctionSocialReview::class);
    }

    public function socialReviewLabel(): string
    {
        return match ($this->social_review_status) {
            'approved' => $this->hasSocialApproval() ? 'Disetujui' : 'Perlu verifikasi ulang',
            'blocked' => 'Jangan posting',
            default => 'Belum diverifikasi',
        };
    }

    public function save(array $options = [])
    {
        if (! app()->bound(CatalogueModelWrites::class)) {
            throw new \LogicException('Auction saves require the operating runtime.');
        }

        return app(CatalogueModelWrites::class)->saveAuction($this, fn (): bool => parent::save($options));
    }

    /** @internal For the private approval service while its per-lot lock is held. */
    public function saveWithSocialApprovalLockHeld(): bool
    {
        if (! app()->bound(CatalogueModelWrites::class)) {
            throw new \LogicException('Auction saves require the operating runtime.');
        }

        return parent::save();
    }

    public static function generateUniqueSlug(?string $title, ?string $externalId, ?int $ignoreId = null): string
    {
        // Real upstream titles can be 1000+ chars (e.g. lots that list every
        // hotel suite individually). Trim the title-derived part to a safe
        // length BEFORE slugifying so the resulting slug always fits in the
        // VARCHAR(255) `slug` column with room for a duplicate suffix.
        $titlePart = mb_substr((string) ($title ?? 'lelang'), 0, 200);
        $tail = $externalId ? mb_substr((string) $externalId, -8) : '';
        $base = Str::slug($titlePart.($tail ? '-'.$tail : '')) ?: 'lelang';
        $base = mb_substr($base, 0, 240);
        $slug = $base;
        $suffix = 1;
        while (
            static::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function deals(): HasMany
    {
        return $this->hasMany(AuctionDeal::class);
    }

    /**
     * Limit price per are (1 are = 100 m²), or null when `luas` is unknown or
     * zero so the UI shows a placeholder instead of dividing by zero.
     *
     * `luas` is stored in m². This used to be based on a marked-up selling
     * price; lots are published at their limit price now, so the basis changed
     * but the figure is still the useful way to compare lots.
     */
    public function getHargaLimitPerAreAttribute(): ?int
    {
        $luasM2 = (float) ($this->luas ?? 0);

        if ($luasM2 <= 0) {
            return null;
        }

        return (int) round((int) $this->harga_limit / ($luasM2 / 100.0));
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /** Rows the lelang.go.id sync owns and may overwrite. */
    public function scopeFromUpstream($query)
    {
        return $query->where('source', self::SOURCE_UPSTREAM);
    }

    public function isFromUpstream(): bool
    {
        return $this->source === self::SOURCE_UPSTREAM;
    }
}
