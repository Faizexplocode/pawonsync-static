<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['seller_id', 'pesanan_id', 'tanggal', 'total_porsi', 'waktu'])]
class KalkulasiBahan extends Model
{
    protected $table = 'kalkulasi_bahan';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'total_porsi' => 'integer',
            'waktu' => 'datetime',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'pesanan_id');
    }

    public function detailKalkulasi(): HasMany
    {
        return $this->hasMany(DetailKalkulasi::class, 'kalkulasi_bahan_id');
    }
}
