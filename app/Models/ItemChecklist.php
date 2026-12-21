<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['packaging_checklist_id', 'item_pesanan_id', 'dicentang'])]
class ItemChecklist extends Model
{
    protected $table = 'item_checklist';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'dicentang' => 'boolean',
        ];
    }

    public function packagingChecklist(): BelongsTo
    {
        return $this->belongsTo(PackagingChecklist::class, 'packaging_checklist_id');
    }

    public function itemPesanan(): BelongsTo
    {
        return $this->belongsTo(ItemPesanan::class, 'item_pesanan_id');
    }
}
