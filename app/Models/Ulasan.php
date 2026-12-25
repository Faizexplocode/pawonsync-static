<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pesanan_id', 'rating', 'komentar', 'pilihan', 'foto_url', 'tampilkan_nama', 'waktu'])]
class Ulasan extends Model
{
    protected $table = 'ulasan';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'tampilkan_nama' => 'boolean',
            'waktu' => 'datetime',
        ];
    }

    /**
     * Nama pengulas sesuai pengaturan nama buyer.
     */
    public function namaPengulas(): string
    {
        if (! $this->tampilkan_nama) {
            return 'Pelanggan PawonSync';
        }

        return $this->pesanan?->buyer?->nama ?? 'Pelanggan PawonSync';
    }

    /**
     * @return array<int, string>
     */
    public function daftarPilihan(): array
    {
        return array_values(array_filter(explode(',', (string) $this->pilihan)));
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'pesanan_id');
    }
}
