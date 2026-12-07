<?php

namespace App\Http\Controllers\Buyer;

use App\Enums\StatusPengiriman;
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
 * BUC-5: Mengonfirmasi Pesanan Tiba (KonfirmasiPengirimanController).
 */
class KonfirmasiPengirimanController extends Controller
{
    /**
     * Diagram 3 TampilkanBuktiPengiriman().
     */
    public function tampilkanBuktiPengiriman(Request $request, Pesanan $pesanan): View
    {
        $this->pastikanSudahDelivered($request, $pesanan);

        // Diagram 8, 10, 12: data pengiriman dan kurir, bukti pengiriman, foto bukti.
        $pengiriman = $pesanan->pengiriman()->with(['kurir', 'buktiSerahTerima'])->firstOrFail();

        return view('buyer.tiba', [
            'order' => PawonSync::pesananDetail($pesanan),
            'pengiriman' => $pengiriman,
            'lokasiTiba' => $pengiriman->lokasiTerakhir(),
        ]);
    }

    /**
     * Diagram 18 KonfirmasiKedatanganPesanan().
     */
    public function konfirmasiKedatanganPesanan(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanSudahDelivered($request, $pesanan);

        if ($pesanan->status === StatusPesanan::Selesai) {
            return redirect()->route('buyer.pesanan.detail', $pesanan);
        }

        DB::transaction(function () use ($pesanan) {
            // Diagram 19: ubah status jadi Completed.
            $pesanan->update(['status' => StatusPesanan::Selesai]);

            Notifikasi::kirim($pesanan->seller_id, $pesanan->id, 'Buyer mengonfirmasi pesanan '.$pesanan->kode().' sudah diterima.');
            Notifikasi::kirim($pesanan->pengiriman->kurir_id, $pesanan->id, 'Buyer mengonfirmasi serah terima pesanan '.$pesanan->kode().'.');
        });

        return redirect()->route('buyer.pesanan.detail', $pesanan)
            ->with('status', 'Terima kasih! Pesanan sudah selesai.');
    }

    /**
     * Diagram 4-7: ambil data order; 404 kalau belum berstatus delivered.
     */
    private function pastikanSudahDelivered(Request $request, Pesanan $pesanan): void
    {
        abort_unless($pesanan->buyer_id === $request->user()->id, 403);

        $delivered = $pesanan->pengiriman?->status === StatusPengiriman::Tiba
            && in_array($pesanan->status, [StatusPesanan::Dikirim, StatusPesanan::Selesai], true);

        abort_unless($delivered, 404);
    }
}
