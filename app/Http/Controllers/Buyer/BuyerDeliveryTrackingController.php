<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\Pengiriman;
use App\Models\Pesanan;
use App\Support\PawonSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * BUC-4: Memantau Live Tracking & Departure Gate Kurir.
 *
 * Boundary: live_tracking20 (buyer.tracking).
 * Entity: orders (Pesanan), deliveries (Pengiriman), couriers (User kurir), courier_locations (LokasiKurir).
 */
class BuyerDeliveryTrackingController extends Controller
{
    /**
     * GET /buyer/orders/{order}/tracking -> showCourierTracking().
     */
    public function showCourierTracking(Request $request, Pesanan $order): View|RedirectResponse
    {
        $this->ambilDataOrder($request, $order);

        $pengiriman = $this->ambilStatusPengiriman($order);

        if (! $pengiriman) {
            return redirect()->route('buyer.pesanan.detail', $order)
                ->withErrors(['tracking' => 'Pesanan ini belum memiliki data pengiriman.']);
        }

        $lokasi = $pengiriman->lokasiKurir;

        return view('buyer.tracking', [
            'order' => PawonSync::pesananDetail($order),
            'pengiriman' => $pengiriman,
            'kurir' => $pengiriman->kurir,
            'lokasi' => $lokasi,
            'terakhir' => $lokasi->last(),
            'progress' => match ($pengiriman->status->value) {
                'berangkat' => 65,
                'tiba' => 100,
                default => 25,
            },
        ]);
    }

    /**
     * GET /buyer/orders/{order}/tracking/location -> getCourierLocationEta().
     */
    public function getCourierLocationEta(Request $request, Pesanan $order): JsonResponse
    {
        $this->ambilDataOrder($request, $order);

        $pengiriman = $this->ambilStatusPengiriman($order);
        abort_unless($pengiriman !== null, 404);

        $terakhir = $pengiriman->lokasiTerakhir();

        return response()->json([
            'status' => $pengiriman->status->value,
            'latitude' => $terakhir ? (float) $terakhir->latitude : null,
            'longitude' => $terakhir ? (float) $terakhir->longitude : null,
            'waktu' => $terakhir?->waktu?->toIso8601String(),
            'eta_menit' => $pengiriman->eta_menit,
        ]);
    }

    private function ambilDataOrder(Request $request, Pesanan $order): void
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);
    }

    private function ambilStatusPengiriman(Pesanan $order): ?Pengiriman
    {
        return $order->pengiriman()->with(['kurir', 'lokasiKurir'])->first();
    }
}
