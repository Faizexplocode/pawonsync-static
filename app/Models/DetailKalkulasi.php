<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kalkulasi_bahan_id', 'bahan_baku_id', 'kebutuhan', 'stok_tersedia'])]
class DetailKalkulasi extends Model
{
    protected $table = 'detail_kalkulasi';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'kebutuhan' => 'decimal:2',
            'stok_tersedia' => 'decimal:2',
        ];
    }

    public function kalkulasiBahan(): BelongsTo
    {
        return $this->belongsTo(KalkulasiBahan::class, 'kalkulasi_bahan_id');
    }

    public function bahanBaku(): BelongsTo
    {
        return $this->belongsTo(BahanBaku::class, 'bahan_baku_id');
    }
}
