<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['menu_id', 'bahan_baku_id', 'jumlah_per_porsi'])]
class KomponenResep extends Model
{
    protected $table = 'komponen_resep';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'jumlah_per_porsi' => 'decimal:2',
        ];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(MenuKatering::class, 'menu_id');
    }

    public function bahanBaku(): BelongsTo
    {
        return $this->belongsTo(BahanBaku::class, 'bahan_baku_id');
    }
}
