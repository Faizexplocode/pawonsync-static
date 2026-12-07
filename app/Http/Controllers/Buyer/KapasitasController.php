<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\KalenderKapasitas;
use Illuminate\Validation\ValidationException;

/**
 * BUC-2: Membuat Pesanan Katering Baru (kapasitasController).
 */
class KapasitasController extends Controller
{
    private const KAPASITAS_HARIAN_BAWAAN = 200;

    /**
     * Diagram 2.1.1.1 cekKapasitasHarian(tanggalPesanan). Harus dipanggil di dalam transaksi
     * karena baris kapasitas dikunci sampai pesanan tersimpan.
     */
    public function cekKapasitasHarian(int $sellerId, string $tanggalPesanan, int $porsi): KalenderKapasitas
    {
        $kapasitas = $this->periksaKapasitas($sellerId, $tanggalPesanan);

        if ($kapasitas->sisa() < $porsi) {
            throw ValidationException::withMessages([
                'tanggal_acara' => 'Kapasitas dapur pada tanggal tersebut tidak mencukupi. Sisa '.$kapasitas->sisa().' porsi.',
            ]);
        }

        return $kapasitas;
    }

    /**
     * Diagram 2.1.1.1.1 periksaKapasitas(tanggalPesanan) ke entity kalenderKapasitas.
     */
    private function periksaKapasitas(int $sellerId, string $tanggal): KalenderKapasitas
    {
        $kapasitas = KalenderKapasitas::query()
            ->where('seller_id', $sellerId)
            ->whereDate('tanggal', $tanggal)
            ->lockForUpdate()
            ->first();

        if ($kapasitas !== null) {
            return $kapasitas;
        }

        $baru = KalenderKapasitas::query()->createOrFirst(
            ['seller_id' => $sellerId, 'tanggal' => $tanggal],
            ['kapasitas_maks' => self::KAPASITAS_HARIAN_BAWAAN],
        );

        return KalenderKapasitas::query()->whereKey($baru->id)->lockForUpdate()->firstOrFail();
    }
}
