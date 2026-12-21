<?php

namespace Database\Seeders;

use App\Models\BahanBaku;
use App\Models\KomponenResep;
use App\Models\MenuKatering;
use Illuminate\Database\Seeder;

/**
 * Standar resep (KomponenResep) dan stok bahan (BahanBaku) untuk demo SUC-2 dan SUC-3.
 * Hanya menambah data yang belum ada, jadi aman dijalankan ke database bersama:
 * php artisan db:seed --class=ResepSeeder
 */
class ResepSeeder extends Seeder
{
    /**
     * nama menu => [[nama bahan, satuan, jumlah per porsi, stok awal]].
     *
     * @var array<string, array<int, array{0: string, 1: string, 2: float, 3: float}>>
     */
    private const RESEP = [
        'Nasi Box Ayam Geprek' => [
            ['Beras', 'kg', 0.12, 25],
            ['Ayam potong', 'kg', 0.15, 6],
            ['Cabai rawit', 'kg', 0.01, 1],
            ['Minyak goreng', 'liter', 0.02, 5],
        ],
        'Nasi Box Rendang Spesial' => [
            ['Beras', 'kg', 0.12, 25],
            ['Daging sapi', 'kg', 0.1, 4],
            ['Santan', 'liter', 0.05, 3],
            ['Bumbu rendang', 'kg', 0.02, 2],
        ],
        'Snack Box Rapat Lengkap' => [
            ['Tepung terigu', 'kg', 0.05, 10],
            ['Gula pasir', 'kg', 0.02, 5],
            ['Telur', 'butir', 1, 60],
        ],
        'Prasmanan Nusantara' => [
            ['Beras', 'kg', 0.15, 25],
            ['Ayam potong', 'kg', 0.1, 6],
            ['Sayur campur', 'kg', 0.08, 5],
        ],
        'Tumpeng Mini Syukuran' => [
            ['Beras', 'kg', 0.15, 25],
            ['Kunyit', 'kg', 0.005, 1],
            ['Telur', 'butir', 0.5, 60],
        ],
        'Paket Arisan 50 Porsi' => [
            ['Beras', 'kg', 0.12, 25],
            ['Ayam potong', 'kg', 0.12, 6],
            ['Sayur campur', 'kg', 0.06, 5],
        ],
    ];

    public function run(): void
    {
        foreach (self::RESEP as $namaMenu => $komponen) {
            $menu = MenuKatering::where('nama', $namaMenu)->first();

            if (! $menu) {
                continue;
            }

            foreach ($komponen as [$namaBahan, $satuan, $jumlahPerPorsi, $stok]) {
                $bahan = BahanBaku::firstOrCreate(
                    ['seller_id' => $menu->seller_id, 'nama' => $namaBahan],
                    ['satuan' => $satuan, 'stok' => $stok],
                );

                KomponenResep::firstOrCreate(
                    ['menu_id' => $menu->id, 'bahan_baku_id' => $bahan->id],
                    ['jumlah_per_porsi' => $jumlahPerPorsi],
                );
            }
        }
    }
}
