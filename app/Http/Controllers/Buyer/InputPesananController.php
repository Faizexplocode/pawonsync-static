<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Support\Keranjang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * BUC-2: Membuat Pesanan Katering Baru (inputPesananController).
 */
class InputPesananController extends Controller
{
    /**
     * Diagram 2.1.1 validasiInputPesanan(inputPesanan), lalu 2.2.1 buatPesanan(dataPesanan).
     */
    public function validasiInputPesanan(
        Request $request,
        KapasitasController $kapasitasController,
        BuatPesananController $buatPesananController,
    ): RedirectResponse {
        $input = $request->validate([
            'tanggal_acara' => ['required', 'date', 'after_or_equal:today'],
            'waktu_acara' => ['required', 'date_format:H:i'],
            'alamat_venue' => ['required', 'string', 'max:500'],
        ]);

        $cart = Keranjang::ambil($request);
        $items = Keranjang::rincian($cart);

        $this->pastikanItemValid($items);

        $dataPesanan = [
            ...$input,
            'buyer_id' => $request->user()->id,
            'seller_id' => (int) $cart['seller_id'],
            'jumlah_porsi' => (int) collect($items)->sum('qty'),
            'total_harga' => (float) collect($items)->sum('subtotal'),
        ];

        // Cek kapasitas dan simpan pesanan satu transaksi supaya kuota tidak terjual dua kali.
        $pesanan = DB::transaction(function () use ($dataPesanan, $items, $kapasitasController, $buatPesananController) {
            $kapasitas = $kapasitasController->cekKapasitasHarian(
                $dataPesanan['seller_id'],
                $dataPesanan['tanggal_acara'],
                $dataPesanan['jumlah_porsi'],
            );

            return $buatPesananController->buatPesanan($dataPesanan, $items, $kapasitas);
        });

        $request->session()->forget('keranjang');

        return redirect()->route('buyer.pembayaran', $pesanan);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function pastikanItemValid(array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages(['keranjang' => 'Keranjang masih kosong.']);
        }

        $min = (int) config('katalog.min_porsi', 30);

        foreach ($items as $item) {
            if ($item['qty'] < $min) {
                throw ValidationException::withMessages([
                    'keranjang' => $item['menu_nama'].' minimal '.$min.' porsi per item.',
                ]);
            }
        }
    }
}
