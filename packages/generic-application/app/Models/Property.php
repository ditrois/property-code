<?php

namespace App\Models;

use App\Contracts\CatalogueModelWrites;
use App\Support\PropertySlug;
use App\Traits\HasActivityLogs;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Property extends Model
{
    use HasActivityLogs, HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        if (app()->bound(CatalogueModelWrites::class)) {
            app(CatalogueModelWrites::class)->registerPropertyHooks();
        }
    }

    public static function generateUniqueSlug(?string $title, ?int $ignoreId = null, array $reserved = []): string
    {
        $base = rtrim(Str::limit(PropertySlug::base($title), 180, ''), '-');
        $slug = $base;
        $suffix = 1;
        while (self::slugIsTaken($slug, $ignoreId) || in_array($slug, $reserved, true)) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public static function slugIsTaken(string $slug, ?int $ignoreId = null): bool
    {
        return static::withTrashed()->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()
            || PropertySlugHistory::where('slug', $slug)
                ->when($ignoreId, fn ($query) => $query->where('property_id', '!=', $ignoreId))->exists();
    }

    public function save(array $options = [])
    {
        if (! app()->bound(CatalogueModelWrites::class)) {
            throw new \LogicException('Property saves require the operating runtime.');
        }

        // A failed slug update must not leave an alias without its canonical change.
        if (! $this->exists || $this->isDirty('slug')
            || (array_key_exists('slug', $this->getAttributes()) && empty($this->slug))) {
            return DB::transaction(fn () => parent::save($options));
        }

        return parent::save($options);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function marketplaceCode(): HasOne
    {
        return $this->hasOne(MarketplacePropertyCode::class);
    }

    public function fbMarketplaceListings(): HasMany
    {
        return $this->hasMany(FbMarketplaceListing::class);
    }

    protected $fillable = [
        'title',
        'slug',
        'type',
        'photos',
        'photo_shm',
        'shm_not_provided',
        'photo_denah',
        'primary_image',
        'photo_zona',
        'video',
        'harga_nett',
        'harga_jual',
        'hide_price',
        'harga_per',
        'komisi',
        'category_id',
        'location_id',
        'luas_tanah',
        'luas_bangunan',
        'hadap_ke',
        'lebar_jalan',
        'akses_jalan',
        'hook',
        'lebar_depan',
        'panjang',
        'jumlah_kamar',
        'luas_kamar',
        'jumlah_kamar_mandi',
        'daya_listrik',
        'air',
        'jumlah_lantai',
        'carport',
        'selling_points',
        'link_gdrive',
        'status',
        'zona',
        'titik_koordinat',
        'pajak',
        'benefit_tambahan',
        'detail_lainnya',
        'private_details',
        'link_gmaps',
        'link_gmaps_share',
        'property_lister_id',
        'status_updated_at',
        'verified_at',
        'buyer_matching_analyzed_at',
        'posted_on_rumah123_at',
        'posted_on_rumah123',
        'note_lokasi',
        'priority',
    ];

    public const HARGAPER_ARE = 'are';

    public const HARGAPER_GLOBAL = 'global';

    public const PRIORITY_HIGH = 'High Priority';

    public const PRIORITY_MEDIUM = 'Medium Priority';

    public const PRIORITY_LOW = 'Low Priority';

    public const PRIORITY_PAID_ENDORSE = 'Paid Endorse';

    public static function getHargaPerOptions(): array
    {
        return [
            self::HARGAPER_ARE => 'Per Are',
            self::HARGAPER_GLOBAL => 'Global',
        ];
    }

    public static function getPriorityOptions(): array
    {
        return [
            self::PRIORITY_HIGH => 'High Priority',
            self::PRIORITY_PAID_ENDORSE => 'Paid Endorse',
            self::PRIORITY_MEDIUM => 'Medium Priority',
            self::PRIORITY_LOW => 'Low Priority',
        ];
    }

    protected $casts = [
        'rumah123_type_anchor' => 'array',
        'rumah123_title_price_changed_at' => 'datetime',
        'fb_title_price_changed_at' => 'datetime',
        'photos' => 'array',
        'photo_shm' => 'array',
        'photo_denah' => 'array',
        'photo_zona' => 'array',
        'video' => 'array',
        'hadap_ke' => 'array',
        'selling_points' => 'array',
        'benefit_tambahan' => 'array',
        'hook' => 'boolean',
        'hide_price' => 'boolean',
        'shm_not_provided' => 'boolean',
        'status_updated_at' => 'datetime',
        'verified_at' => 'datetime',
        'buyer_matching_analyzed_at' => 'datetime',
        'posted_on_rumah123_at' => 'datetime',
        'harga_per' => 'string',
    ];

    /** Public payloads must never carry hidden amounts, even in HTML/JSON source. */
    public function publicPriceData(): array
    {
        $hidden = (bool) $this->hide_price;
        $price = $hidden ? null : $this->harga_jual;
        $total = $hidden ? null : $this->harga_global;

        return [
            'hide_price' => $hidden,
            'price' => $price,
            'price_formatted' => $price === null ? null : format_price_idr($price),
            'price_per' => $hidden ? null : $this->harga_per,
            'total_price' => $total,
            'total_price_formatted' => $total === null ? null : format_price_idr($total),
        ];
    }

    /** Also withhold explicitly written monetary amounts in marketing text. */
    public function publicText(?string $text): string
    {
        if (! $this->hide_price) {
            return (string) $text;
        }

        return trim(preg_replace(
            '/(?:\b(?:Rp\.?|IDR)\s*\d[\d.,]*(?:\s*(?:juta|jt|miliar|milyar|ribu|rb|m))?|\b\d[\d.,]*\s*(?:juta|jt|miliar|milyar|ribu|rb)\b)(?:\s*(?:\/|per\s+)(?:are|bulan|tahun))?/iu',
            'Hubungi kami untuk harga',
            (string) $text,
        ) ?? '');
    }

    public function publicTexts(?array $texts): array
    {
        return array_map(
            fn ($text) => $this->publicText(is_array($text) ? (string) ($text['value'] ?? '') : (string) $text),
            $texts ?? [],
        );
    }

    protected function postedOnRumah123(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->posted_on_rumah123_at !== null,
            set: fn (mixed $value) => [
                'posted_on_rumah123_at' => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                    ? ($this->posted_on_rumah123_at ?? now())
                    : null,
            ],
        );
    }

    /**
     * The image that should lead every public surface: card thumbnails, the
     * detail hero, the OG tag and structured data.
     *
     * `primary_image` wins when it is set and still exists — it may point at a
     * floor plan, which is the main reason the field exists. A stale value (the
     * chosen image was deleted) falls back rather than rendering nothing; the
     * column keeps its stale path until the next save, so resolving defensively
     * here is what stops that showing up as a broken listing.
     */
    public function coverImagePath(): ?string
    {
        $photos = $this->imagePaths('photos');
        $primary = trim((string) ($this->primary_image ?? ''));

        if ($primary !== '' && in_array($primary, array_merge($photos, $this->imagePaths('photo_denah')), true)) {
            return $primary;
        }

        return $photos[0] ?? null;
    }

    /**
     * Gallery order for the detail page, primary first.
     *
     * A primary that came from `photo_denah` is prepended rather than merged in
     * wholesale, so the gallery still shows photos — but the first image always
     * matches the thumbnail. Anything else would have a card and its own detail
     * page leading with different pictures.
     *
     * @return array<int, string>
     */
    public function galleryImagePaths(): array
    {
        $photos = $this->imagePaths('photos');
        $cover = $this->coverImagePath();

        if ($cover === null) {
            return $photos;
        }

        return array_values(array_merge(
            [$cover],
            array_filter($photos, fn (string $photo): bool => $photo !== $cover),
        ));
    }

    /**
     * @return array<int, string>
     */
    private function imagePaths(string $attribute): array
    {
        $value = $this->{$attribute};

        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return array_values(array_filter(
            array_map(fn ($item) => is_string($item) ? trim($item) : '', (array) $value),
            fn (string $item): bool => $item !== '',
        ));
    }

    public function isVerified(): bool
    {
        return ! empty($this->verified_at);
    }

    public function category()
    {
        return $this->belongsTo(PropertyCategory::class);
    }

    public function people()
    {
        return $this->belongsToMany(People::class, 'property_people');
    }

    public function statusConfirmations(): HasMany
    {
        return $this->hasMany(PropertyStatusConfirmation::class);
    }

    public function buyerMatches()
    {
        return $this->hasMany(BuyerPropertyMatch::class);
    }

    public function lister()
    {
        return $this->belongsTo(User::class, 'property_lister_id');
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function socialMediaPosts()
    {
        return $this->hasMany(SocialMediaPost::class);
    }

    public function latestBufferPost()
    {
        return $this->hasOne(BufferPost::class)
            ->ofMany(['posted_at' => 'max', 'id' => 'max'], fn ($query) => $query->where('status', BufferPost::STATUS_POSTED));
    }

    /**
     * Calculate global price (harga global)
     * If harga_per is 'are', multiply harga_jual by luas_tanah and divide by 100
     * Otherwise, return harga_jual as is
     */
    public function getHargaGlobalAttribute($value = null): ?float
    {
        if ($this->getConnection()->getDriverName() === 'sqlite') {
            // Partial projections may contain only the generated value. Full
            // models compute from current source attributes so an edit does not
            // expose the pre-save generated value cached on the model instance.
            if (! array_key_exists('harga_jual', $this->attributes)) {
                return $value === null ? null : (float) $value;
            }
            if ($this->harga_jual === null) {
                return null;
            }

            return round($this->harga_per === self::HARGAPER_ARE && $this->luas_tanah !== null
                ? $this->harga_jual * $this->luas_tanah / 100 : $this->harga_jual, 2);
        }

        if ($this->harga_per === self::HARGAPER_ARE && $this->luas_tanah) {
            return $this->harga_jual * ($this->luas_tanah / 100);
        }

        return $this->harga_jual;
    }
}
