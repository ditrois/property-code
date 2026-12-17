<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AuctionDeal extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_LEAD = 'lead';

    public const STATUS_FEE_PAID = 'fee_paid';

    public const STATUS_AGREEMENT_SIGNED = 'agreement_signed';

    public const STATUS_BIDDING = 'bidding';

    public const STATUS_WON = 'won';

    public const STATUS_LOST = 'lost';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_CANCELLED = 'cancelled';

    public const BID_NOT_STARTED = 'not_started';

    public const BID_BIDDING = 'bidding';

    public const BID_WON = 'won';

    public const BID_LOST = 'lost';

    public const SETTLE_PENDING = 'pending';

    public const SETTLE_PAPERWORK = 'paperwork';

    public const SETTLE_COMPLETED = 'completed';

    public const SETTLE_CANCELLED = 'cancelled';

    protected $fillable = [
        'auction_id',
        'buyer_person_id',
        'agent_user_id',
        'buyer_name',
        'buyer_phone',
        'commission_rate',
        'upfront_fee_amount',
        'upfront_fee_paid_at',
        'agreement_signed_at',
        'agreement_file_path',
        'down_payment_amount',
        'down_payment_paid_at',
        'max_bid_amount',
        'bid_status',
        'win_price',
        'commission_amount',
        'settlement_status',
        'status',
        'notes',
    ];

    protected $casts = [
        'upfront_fee_paid_at' => 'datetime',
        'agreement_signed_at' => 'datetime',
        'down_payment_paid_at' => 'datetime',
        'commission_rate' => 'float',
        'upfront_fee_amount' => 'integer',
        'down_payment_amount' => 'integer',
        'max_bid_amount' => 'integer',
        'win_price' => 'integer',
        'commission_amount' => 'integer',
    ];

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(People::class, 'buyer_person_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_user_id');
    }

    public static function statusOptions(): array
    {
        return [
            self::STATUS_LEAD => 'Lead',
            self::STATUS_FEE_PAID => 'Fee Awal Dibayar',
            self::STATUS_AGREEMENT_SIGNED => 'Perjanjian Ditandatangani',
            self::STATUS_BIDDING => 'Sedang Lelang',
            self::STATUS_WON => 'Menang Lelang',
            self::STATUS_LOST => 'Kalah Lelang',
            self::STATUS_SETTLED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
        ];
    }

    public function canRecordFeePaid(): bool
    {
        return $this->status === self::STATUS_LEAD;
    }

    public function canMarkAgreementSigned(): bool
    {
        return $this->status === self::STATUS_FEE_PAID;
    }

    public function canMarkBidding(): bool
    {
        return $this->status === self::STATUS_AGREEMENT_SIGNED;
    }

    public function canRecordBidResult(): bool
    {
        return $this->status === self::STATUS_BIDDING;
    }

    public function canMarkSettled(): bool
    {
        return $this->status === self::STATUS_WON;
    }

    public function recordFeePaid(?\DateTimeInterface $paidAt = null): void
    {
        $this->fill([
            'upfront_fee_paid_at' => $paidAt ?? now(),
            'status' => self::STATUS_FEE_PAID,
        ])->save();
    }

    public function markAgreementSigned(?string $filePath = null, ?\DateTimeInterface $signedAt = null): void
    {
        $this->fill([
            'agreement_file_path' => $filePath ?? $this->agreement_file_path,
            'agreement_signed_at' => $signedAt ?? now(),
            'status' => self::STATUS_AGREEMENT_SIGNED,
        ])->save();
    }

    public function markBiddingStarted(): void
    {
        $this->fill([
            'bid_status' => self::BID_BIDDING,
            'status' => self::STATUS_BIDDING,
        ])->save();
    }

    /**
     * Commission is a share of what the lot actually sold for, using the rate
     * stored on this deal rather than the current config default — a rate change
     * must not restate a deal that has already been agreed.
     */
    public function recordBidWon(int $winPrice): void
    {
        $commission = (int) round($winPrice * (float) $this->commission_rate);
        $this->fill([
            'bid_status' => self::BID_WON,
            'win_price' => $winPrice,
            'commission_amount' => $commission,
            'status' => self::STATUS_WON,
            'settlement_status' => self::SETTLE_PAPERWORK,
        ])->save();
    }

    public function recordBidLost(): void
    {
        $this->fill([
            'bid_status' => self::BID_LOST,
            'commission_amount' => (int) $this->upfront_fee_amount,
            'status' => self::STATUS_LOST,
            'settlement_status' => self::SETTLE_COMPLETED,
        ])->save();
    }

    public function markSettled(): void
    {
        $this->fill([
            'settlement_status' => self::SETTLE_COMPLETED,
            'status' => self::STATUS_SETTLED,
        ])->save();
    }
}
