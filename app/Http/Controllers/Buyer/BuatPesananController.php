<?php

namespace App\Http\Controllers\Buyer;

use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Models\KalenderKapasitas;
use App\Models\Notifikasi;
use App\Models\Pesanan;

/**
 * BUC-2: Membuat Pesanan Katering Baru (buatPesananController).
 */
class BuatPesananController extends Controller
{
    /**
     * Diagram 2.2.1 buatPesanan(dataPesanan).
     *
     * @param  array<string, mixed>  $dataPesanan
     * @param  array<int, array<string, mixed>>  $items
     */
    public function buatPesanan(array $dataPesanan, array $items, KalenderKapasitas $kapasitas): Pesanan
    {
        $pesanan = $this->simpanPesanan($dataPesanan, $items);

        $kapasitas->increment('terpakai', $dataPesanan['jumlah_porsi']);

        Notifikasi::kirim($pesanan->seller_id, $pesanan->id, 'Pesanan baru untuk '.$pesanan->alamat_venue.' menunggu pembayaran buyer.');
        Notifikasi::kirim($pesanan->buyer_id, $pesanan->id, 'Pesanan '.$pesanan->kode().' dibuat. Selesaikan pembayaran agar seller dapat memproses.');

        return $pesanan;
    }

    /**
     * Diagram 2.2.1.1 simpanPesanan(dataPesanan) ke entity pesanan.
     *
     * @param  array<string, mixed>  $dataPesanan
     * @param  array<int, array<string, mixed>>  $items
     */
    private function simpanPesanan(array $dataPesanan, array $items): Pesanan
    {
        $pesanan = Pesanan::create([...$dataPesanan, 'status' => StatusPesanan::MenungguPembayaran]);

        foreach ($items as $item) {
            $itemPesanan = $pesanan->itemPesanan()->create([
                'menu_id' => $item['menu_id'],
                'paket_id' => $item['paket_id'],
                'qty' => $item['qty'],
            ]);

            $itemPesanan->opsiTambahan()->sync($item['opsi_ids']);
        }

        return $pesanan;
    }
}
