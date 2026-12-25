<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Support\DeliveryService;
use App\Support\PawonSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SUC-6: Menugaskan Kurir.
 *
 * Boundary: CourierAssignmentPage (seller.kurir).
 */
class DeliveryController extends Controller
{
    public function __construct(private DeliveryService $deliveryService) {}

    /**
     * 2 showAssignment(orderId).
     */
    public function showAssignment(Request $request, Pesanan $pesanan): View
    {
        $this->pastikanMilik($request, $pesanan);

        $data = $this->deliveryService->getAssignmentData($pesanan);

        return view('seller.kurir', [
            'order' => PawonSync::pesananDetail($pesanan),
            'pesanan' => $pesanan,
            'couriers' => $data['couriers'],
            'packagingSiap' => $data['packagingSiap'],
            'pengiriman' => $pesanan->pengiriman,
        ]);
    }

    /**
     * 14 assignCourier(orderId, courierId).
     */
    public function assignCourier(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        $data = $request->validate([
            'kurir_id' => ['required', 'integer', 'exists:users,id'],
            'eta_menit' => ['nullable', 'integer', 'min:5', 'max:600'],
            'instruksi' => ['nullable', 'string', 'max:500'],
        ]);

        $kurir = $this->deliveryService->assignCourier($pesanan, (int) $data['kurir_id'], $data);

        return redirect()->route('seller.pesanan.detail', $pesanan)
            ->with('status', 'Kurir '.$kurir->nama.' berhasil ditugaskan.');
    }

    private function pastikanMilik(Request $request, Pesanan $pesanan): void
    {
        abort_unless($pesanan->seller_id === $request->user()->id, 403);
    }
}
