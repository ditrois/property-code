<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Audio extends Model
{
    use HasFactory;

    // Laravel's pluraliser treats "audio" as already-plural; force the
    // migration's table name instead of letting Eloquent guess "audio".
    protected $table = 'audios';

    public const CATEGORY_BALI = 'Lagu Bali';
    public const CATEGORY_INDO = 'Lagu Indo';
    public const CATEGORY_LUAR = 'Lagu Luar';

    protected $fillable = [
        'name',
        'category',
        'file_path',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * The three fixed audio categories as value => label. Used by the Audio
     * form and the Buffer account's audio-category selector.
     *
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        return [
            self::CATEGORY_BALI => self::CATEGORY_BALI,
            self::CATEGORY_INDO => self::CATEGORY_INDO,
            self::CATEGORY_LUAR => self::CATEGORY_LUAR,
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
