<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RiwayatCekLokasi extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'riwayat_cek_lokasis';

    protected $fillable = [
        'buyer_id',
        'property_id',
        'note',
        'cek_at',
        'created_by',
    ];

    protected $casts = [
        'cek_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (RiwayatCekLokasi $model) {
            if (auth()->check() && empty($model->created_by)) {
                $model->created_by = auth()->id();
            }
            if (empty($model->cek_at)) {
                $model->cek_at = now();
            }
        });
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(People::class, 'buyer_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
