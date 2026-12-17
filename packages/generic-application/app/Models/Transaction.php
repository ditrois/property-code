<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'buyer_id',
        'notaris_id',
        'listing_agent_id',
        'buyer_agent_id',
        'listing_agent_bagi_hasil_percentage',
        'buyer_agent_bagi_hasil_percentage',
        'property_id',
        'status',
        'total_commission',
        'commission_payments',
        'notes',
        'created_by',
        'harga_deal_global',
    ];

    protected $casts = [
        'total_commission' => 'decimal:2',
        'commission_payments' => 'array',
        'listing_agent_bagi_hasil_percentage' => 'decimal:2',
        'buyer_agent_bagi_hasil_percentage' => 'decimal:2',
    ];

    protected $attributes = [
        'listing_agent_bagi_hasil_percentage' => 0,
        'buyer_agent_bagi_hasil_percentage' => 0,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'dalam_proses';

    public const STATUS_COMPLETED = 'selesai';

    public static function getStatuses(): array
    {
        return [
            self::STATUS_PENDING => 'Pending',
            self::STATUS_IN_PROGRESS => 'Dalam Proses',
            self::STATUS_COMPLETED => 'Selesai',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(People::class, 'buyer_id');
    }

    public function notaris(): BelongsTo
    {
        return $this->belongsTo(People::class, 'notaris_id');
    }

    public function listingAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'listing_agent_id');
    }

    public function buyerAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_agent_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Total commission actually banked so far, from the payment rows.
     *
     * Distinct from `total_commission`, which is the figure agreed with the
     * owner and may not have arrived — often it arrives in instalments.
     */
    public function commissionReceived(): float
    {
        return collect($this->commission_payments ?? [])
            ->sum(fn ($payment) => (float) ($payment['amount'] ?? 0));
    }

    /**
     * Mirrors each agent's share of the commission into Kas as an expense.
     *
     * Based on what has been RECEIVED, not on `total_commission`. Recording the
     * full share the moment percentages are entered booked an expense against
     * money that had not arrived — Kas showed the payout with no matching income
     * (issue #1021). An agent's share is settled out of commission as it lands,
     * so the expense tracks the income and reaches the full share once the
     * commission is fully paid. Nothing is lost, only the timing changes.
     */
    public function syncBagiHasilKas(?int $userId = null): void
    {
        Kas::where('transaction_id', $this->id)
            ->where('category', Kas::CATEGORY_PROFIT_SHARING)
            ->where('type', Kas::TYPE_EXPENSE)
            ->delete();

        $commissionReceived = $this->commissionReceived();

        // No commission banked yet means nothing is owed yet, so there is no
        // expense to record — not even a zero row, which would just be noise.
        if ($commissionReceived <= 0) {
            return;
        }

        $propertyTitle = $this->property?->title ?? 'Transaksi #'.$this->id;

        $entries = [
            [
                'agent_id' => $this->listing_agent_id,
                'percentage' => (float) $this->listing_agent_bagi_hasil_percentage,
                'role' => 'listing agent',
            ],
            [
                'agent_id' => $this->buyer_agent_id,
                'percentage' => (float) $this->buyer_agent_bagi_hasil_percentage,
                'role' => 'buyer agent',
            ],
        ];

        foreach ($entries as $entry) {
            if ($entry['agent_id'] === null || $entry['percentage'] <= 0) {
                continue;
            }

            $amount = round($commissionReceived * $entry['percentage'] / 100, 2);

            if ($amount <= 0) {
                continue;
            }

            Kas::create([
                'type' => Kas::TYPE_EXPENSE,
                'amount' => $amount,
                'description' => "Komisi {$entry['role']} untuk transaksi {$propertyTitle}",
                'notes' => $this->bagiHasilNote($entry['percentage'], $commissionReceived),
                'transaction_date' => now()->toDateString(),
                'transaction_id' => $this->id,
                'category' => Kas::CATEGORY_PROFIT_SHARING,
                'kas_unit_id' => KasUnit::propertyId(),
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * Spells out the basis on the Kas row, so a part-share is self-explanatory
     * rather than looking like the wrong number.
     */
    private function bagiHasilNote(float $percentage, float $commissionReceived): string
    {
        $note = rtrim(rtrim(number_format($percentage, 2, ',', '.'), '0'), ',')
            .'% dari komisi diterima Rp '.number_format($commissionReceived, 0, ',', '.');

        $total = (float) $this->total_commission;

        if ($total > 0 && $commissionReceived + 0.01 < $total) {
            $note .= ' (dari total Rp '.number_format($total, 0, ',', '.')
                .' — sisanya dicatat saat pembayaran berikutnya masuk)';
        }

        return $note;
    }
}
