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
 * BUC-5: Mengonfirmasi Pesanan Tiba di Venue.
 *
 * Boundary: detail_pengiriman21 (buyer.tiba).
 * Entity: orders (Pesanan), deliveries (Pengiriman), delivery_proofs dan delivery_proof_photos (BuktiSerahTerima).
 */
class BuyerDeliveryConfirmationController extends Controller
{
    /**
     * GET /buyer/orders/{order}/delivery -> showDeliveryProof().
     */
    public function showDeliveryProof(Request $request, Pesanan $order): View
    {
        $this->ambilDataOrder($request, $order);

        $pengiriman = $order->pengiriman()->with(['kurir', 'buktiSerahTerima'])->firstOrFail();

        return view('buyer.tiba', [
            'order' => PawonSync::pesananDetail($order),
            'pengiriman' => $pengiriman,
            'bukti' => $pengiriman->buktiSerahTerima,
            'lokasiTiba' => $pengiriman->lokasiTerakhir(),
        ]);
    }

    /**
     * POST /buyer/orders/{order}/confirm -> confirmOrderArrival().
     */
    public function confirmOrderArrival(Request $request, Pesanan $order): RedirectResponse
    {
        $this->ambilDataOrder($request, $order);

        if ($order->status === StatusPesanan::Selesai) {
            return redirect()->route('buyer.pesanan.detail', $order);
        }

        DB::transaction(function () use ($order) {
            $order->update(['status' => StatusPesanan::Selesai]);

            Notifikasi::kirim($order->seller_id, $order->id, 'Buyer mengonfirmasi pesanan '.$order->kode().' sudah diterima.');
            Notifikasi::kirim($order->pengiriman->kurir_id, $order->id, 'Buyer mengonfirmasi serah terima pesanan '.$order->kode().'.');
        });

        return redirect()->route('buyer.ulasan', $order)
            ->with('status', 'Terima kasih! Pesanan sudah selesai. Yuk beri ulasan.');
    }

    /**
     * Ambil data order: bukan milik buyer -> 403; alt "Order tidak ditemukan atau belum berstatus Delivered" -> 404.
     */
    private function ambilDataOrder(Request $request, Pesanan $order): void
    {
        abort_unless($order->buyer_id === $request->user()->id, 403);

        $delivered = $order->pengiriman?->status === StatusPengiriman::Tiba
            && in_array($order->status, [StatusPesanan::Dikirim, StatusPesanan::Selesai], true);

        abort_unless($delivered, 404);
    }
}
