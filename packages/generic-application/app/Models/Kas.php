<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Kas extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'kas';

    protected $fillable = [
        'type',
        'amount',
        'description',
        'notes',
        'transaction_date',
        'transaction_id',
        'category',
        'kas_unit_id',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_date' => 'date',
    ];

    public const TYPE_INCOME = 'income';

    public const TYPE_EXPENSE = 'expense';

    public const CATEGORY_COMMISSION = 'commission';

    public const CATEGORY_PROFIT_SHARING = 'profit_sharing';

    public const CATEGORY_OTHER = 'other';

    public static function getTypes(): array
    {
        return [
            self::TYPE_INCOME => 'Pendapatan',
            self::TYPE_EXPENSE => 'Pengeluaran',
        ];
    }

    public static function getCategories(): array
    {
        return [
            self::CATEGORY_COMMISSION => 'Komisi',
            self::CATEGORY_PROFIT_SHARING => 'Bagi Hasil',
            self::CATEGORY_OTHER => 'Lainnya',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function kasUnit(): BelongsTo
    {
        return $this->belongsTo(KasUnit::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get total balance (income - expense)
     */
    public static function getBalance(): float
    {
        $income = self::where('type', self::TYPE_INCOME)->sum('amount');
        $expense = self::where('type', self::TYPE_EXPENSE)->sum('amount');

        return $income - $expense;
    }

    /**
     * Get monthly income for a specific month and year
     */
    public static function getMonthlyIncome(int $month, int $year): float
    {
        return self::where('type', self::TYPE_INCOME)
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
    }

    /**
     * Get monthly expense for a specific month and year
     */
    public static function getMonthlyExpense(int $month, int $year): float
    {
        return self::where('type', self::TYPE_EXPENSE)
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
    }

    /**
     * Get total income for a specific calendar year.
     */
    public static function getYearlyIncome(int $year): float
    {
        return self::where('type', self::TYPE_INCOME)
            ->whereYear('transaction_date', $year)
            ->sum('amount');
    }

    /**
     * Get total expense for a specific calendar year.
     */
    public static function getYearlyExpense(int $year): float
    {
        return self::where('type', self::TYPE_EXPENSE)
            ->whereYear('transaction_date', $year)
            ->sum('amount');
    }
}
