<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['seller_id', 'nama', 'satuan', 'stok'])]
class BahanBaku extends Model
{
    protected $table = 'bahan_baku';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'stok' => 'decimal:2',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function komponenResep(): HasMany
    {
        return $this->hasMany(KomponenResep::class, 'bahan_baku_id');
    }
}
