<?php

namespace App\Http\Controllers\Buyer;

use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Support\PawonSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * BUC-2: Membuat Pesanan Katering Baru (pembayaranController).
 */
class PembayaranController extends Controller
{
    /**
     * Diagram 2.3 melakukanPembayaran: menampilkan halaman B7.
     */
    public function muatPembayaran(Request $request, Pesanan $pesanan): View|RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        if ($pesanan->status !== StatusPesanan::MenungguPembayaran) {
            return redirect()->route('buyer.pesanan.detail', $pesanan);
        }

        return view('buyer.pembayaran', [
            'order' => PawonSync::pesananDetail($pesanan),
            'metode' => config('katalog.metode_pembayaran'),
        ]);
    }

    /**
     * Diagram 3.1.1 prosesPembayaran(dataPembayaran).
     */
    public function prosesPembayaranAwal(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        $dataPembayaran = $request->validate([
            'metode' => ['required', 'string', 'in:qris,transfer,cod'],
        ]);

        if ($pesanan->status !== StatusPesanan::MenungguPembayaran) {
            return redirect()->route('buyer.pesanan.detail', $pesanan);
        }

        DB::transaction(function () use ($pesanan, $dataPembayaran) {
            $this->simpanPembayaran($pesanan, $dataPembayaran['metode']);
            $this->perbaruiStatusPesanan($pesanan, StatusPesanan::Dibayar);

            $this->kirimNotifikasiPesanan($pesanan);
        });

        return redirect()->route('buyer.konfirmasi', $pesanan);
    }

    /**
     * Robustness BUC-2: kontrol "Kirim Notifikasi Pesanan" ke entity Notifikasi.
     */
    private function kirimNotifikasiPesanan(Pesanan $pesanan): void
    {
        Notifikasi::kirim($pesanan->seller_id, $pesanan->id, 'Pembayaran pesanan '.$pesanan->kode().' sudah diterima. Konfirmasi pesanan sekarang.');
        Notifikasi::kirim($pesanan->buyer_id, $pesanan->id, 'Pembayaran pesanan '.$pesanan->kode().' berhasil. Menunggu konfirmasi seller.');
    }

    /**
     * Diagram 3.2 KonfirmasiPesanan: halaman B8, hanya untuk pesanan yang sudah dibayar.
     */
    public function tampilkanKonfirmasi(Request $request, Pesanan $pesanan): View|RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        if ($pesanan->status === StatusPesanan::MenungguPembayaran) {
            return redirect()->route('buyer.pembayaran', $pesanan);
        }

        if ($pesanan->status === StatusPesanan::Dibatalkan) {
            return redirect()->route('buyer.pesanan.detail', $pesanan);
        }

        return view('buyer.konfirmasi', [
            'order' => PawonSync::pesananDetail($pesanan),
        ]);
    }

    /**
     * Diagram 3.1.1.1 simpanPembayaran(dataPembayaran) ke entity pembayaran.
     */
    private function simpanPembayaran(Pesanan $pesanan, string $metode): void
    {
        $pesanan->pembayaran()->updateOrCreate([], [
            'jumlah' => $pesanan->total_harga,
            'metode' => $metode,
            'status' => StatusPembayaran::Berhasil,
            'waktu_bayar' => now(),
        ]);
    }

    /**
     * Diagram 3.1.1.2 perbaruiStatusPesanan(statusPesanan) ke entity pesanan.
     */
    private function perbaruiStatusPesanan(Pesanan $pesanan, StatusPesanan $status): void
    {
        $pesanan->update(['status' => $status]);
    }

    private function pastikanMilik(Request $request, Pesanan $pesanan): void
    {
        abort_unless($pesanan->buyer_id === $request->user()->id, 403);
    }
}
