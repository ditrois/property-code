<?php

namespace App\Models;

use App\BuildSafe\FixturePostingFailureReporter as PostingFailureReporter;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BufferAccount extends Model
{
    use HasFactory;

    public const TEST_STATUS_IDLE = 'idle';

    public const TEST_STATUS_GENERATING = 'generating';

    public const TEST_STATUS_READY = 'ready';

    public const TEST_STATUS_FAILED = 'failed';

    public const TEST_STATUS_LOKER_SUBMITTED = 'loker_submitted';

    /**
     * Accounts with this name post from public/seratus_products.json (handmade
     * wood-carving products) instead of from Property rows. See
     * BufferPropertySelector / SeratusProductRepository for the two data paths.
     */
    public const SERATUS_ART_NAME = 'Seratus Art';

    /**
     * "Produk Lain" kinds (issues #358 / #359). Stored in test_product_kind so
     * the matching "Post ke Buffer" button knows what the ready test video is.
     */
    public const PRODUCT_JASA_PENGUKURAN = 'jasa_pengukuran';

    public const PRODUCT_PATOK_BPN = 'patok_bpn';

    public const PRODUCT_JASA_KONTRAKTOR = 'jasa_kontraktor';

    /**
     * "Sosmed Kos" promo reels source their photos from operator-pasted JSON
     * (the foto-kost-gianyar.json format) held in sosmed_kos_json, not from
     * Property rows. One random kos (with its public image URLs) is picked per
     * generated video. See OtherProductMediaResolver::sosmedKosSelection().
     */
    public const PRODUCT_SOSMED_KOS = 'sosmed_kos';

    /**
     * "Jasa Drone" selects up to two portrait videos and five still images
     * from public URLs in jasa_drone_json and renders a branded 60-second reel.
     */
    public const PRODUCT_JASA_DRONE = 'jasa_drone';

    /**
     * "Master CPNS" publishes one untouched image selected from pasted JSON.
     * No video rendering or overlay is involved.
     */
    public const PRODUCT_MASTER_CPNS = 'master_cpns';

    /**
     * Lelang lots. Shares the "other product" test plumbing so the account page
     * gets the same generate/post buttons, but its caption and overlay come from
     * the chosen auction rather than a fixed template.
     */
    public const PRODUCT_LELANG = 'lelang';

    public const PRODUCT_LOKER_GIANYAR = 'loker_gianyar';

    protected $fillable = [
        'user_id',
        'name',
        'access_token',
        'organization_id',
        'channel_ids',
        'whatsapp_number',
        'watermark_text',
        'hide_price',
        'audio_category',
        'promote_jasa_pengukuran',
        'promote_patok_bpn',
        'promote_jasa_kontraktor',
        'promote_sosmed_kos',
        'sosmed_kos_json',
        'promote_jasa_drone',
        'jasa_drone_json',
        'promote_master_cpns',
        'promote_loker_gianyar',
        'promote_lelang',
        'master_cpns_json',
        'posts_per_day',
        'is_active',
        'connected_at',
        'api_quota_state',
        'test_status',
        'test_property_id',
        'test_auction_id',
        'test_auction_review_fingerprint',
        'test_product_kind',
        'test_video_s3_key',
        'test_image_url',
        'test_caption',
        'test_error',
        'test_started_at',
        'test_loker_preview',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'channel_ids' => AsArrayObject::class,
        'posts_per_day' => 'integer',
        'is_active' => 'boolean',
        'hide_price' => 'boolean',
        'promote_jasa_pengukuran' => 'boolean',
        'promote_patok_bpn' => 'boolean',
        'promote_jasa_kontraktor' => 'boolean',
        'promote_sosmed_kos' => 'boolean',
        'promote_jasa_drone' => 'boolean',
        'promote_master_cpns' => 'boolean',
        'promote_loker_gianyar' => 'boolean',
        'promote_lelang' => 'boolean',
        'connected_at' => 'datetime',
        'api_quota_state' => 'array',
        'test_started_at' => 'datetime',
        'test_loker_preview' => 'array',
    ];

    protected $hidden = [
        'access_token',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function testProperty(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'test_property_id');
    }

    /**
     * The auction lot the test slot is holding.
     *
     * Recorded so an operator can test a specific lot, and so a successful test
     * post can be written to buffer_posts — which is what stops the next
     * auto-post from selecting the same lot again.
     */
    public function testAuction(): BelongsTo
    {
        return $this->belongsTo(Auction::class, 'test_auction_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Whether this account sources its posts from the Seratus Art product
     * catalogue instead of from Property listings. Matched on the account name
     * (case-insensitive, trimmed).
     */
    public function isSeratusArt(): bool
    {
        return mb_strtolower(trim((string) $this->name)) === mb_strtolower(self::SERATUS_ART_NAME);
    }

    /**
     * Return channel_ids as a plain array. The AsArrayObject cast wraps the
     * value in an ArrayObject which is awkward to iterate.
     *
     * @return array<int, string>
     */
    public function getSelectedChannelIds(): array
    {
        $value = $this->channel_ids;
        if ($value === null) {
            return [];
        }

        return array_values(array_map('strval', $value->toArray()));
    }

    /**
     * Reset the bertahap test workflow back to idle and clear all related
     * columns. Called after a successful Step 2 post and from manual reset.
     */
    public function clearTestState(): void
    {
        $this->fill([
            'test_status' => self::TEST_STATUS_IDLE,
            'test_property_id' => null,
            'test_auction_id' => null,
            'test_auction_review_fingerprint' => null,
            'test_product_kind' => null,
            'test_video_s3_key' => null,
            'test_image_url' => null,
            'test_caption' => null,
            'test_error' => null,
            'test_started_at' => null,
            'test_loker_preview' => null,
        ])->save();
    }

    /**
     * "Gagal menyiapkan media" was only ever visible to whoever happened to open
     * the panel. Reported the same way a failed post is.
     */
    protected static function booted(): void
    {
        static::saving(function (self $account): void {
            if ($account->promote_loker_gianyar) {
                foreach (['promote_sosmed_kos', 'promote_jasa_drone', 'promote_master_cpns', 'promote_lelang',
                    'promote_jasa_pengukuran', 'promote_patok_bpn', 'promote_jasa_kontraktor'] as $flag) {
                    $account->{$flag} = false;
                }
            }
        });
        static::saved(function (self $account): void {
            if ($account->test_status !== self::TEST_STATUS_FAILED || ! $account->wasChanged('test_status')) {
                return;
            }

            app(PostingFailureReporter::class)->report(
                PostingFailureReporter::KIND_VIDEO,
                (string) $account->test_error,
                [
                    'Akun' => $account->name,
                    'Buffer account' => $account->id,
                    'Produk' => $account->test_product_kind,
                    'Lot lelang' => $account->test_auction_id,
                    'Property' => $account->test_property_id,
                    'Waktu' => $account->test_started_at?->toDateTimeString(),
                ],
            );
        });
    }
}
