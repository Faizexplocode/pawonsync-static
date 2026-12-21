<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\MilestoneDapur;
use App\Models\Pesanan;
use App\Support\PawonSync;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * BUC-3: Memantau Progress Dapur Real Time.
 *
 * Boundary: detail_pesanan19 (buyer.pesanan-detail), foto_progres31 (buyer.foto-progres).
 * Entity: orders (Pesanan), order_milestones dan order_progress_photos (MilestoneDapur).
 */
class BuyerOrderProgressController extends Controller
{
    /**
     * GET /buyer/orders/{order}/progress -> showKitchenProgress().
     */
    public function showKitchenProgress(Request $request, Pesanan $order): View
    {
        $this->ambilDataOrder($request, $order);

        return view('buyer.pesanan-detail', [
            'order' => PawonSync::pesananDetail($order),
            'milestones' => $this->ambilMilestonePengerjaan($order),
        ]);
    }

    /**
     * GET /buyer/orders/{order}/progress/photos -> showProgressPhotos().
     */
    public function showProgressPhotos(Request $request, Pesanan $order): View
    {
        $this->ambilDataOrder($request, $order);

        return view('buyer.foto-progres', [
            'order' => PawonSync::pesananDetail($order),
            'photos' => $this->ambilFotoProgresPerTahap($order),
        ]);
    }

    /**
     * Ambil data order; alt "Order tidak ditemukan atau bukan milik buyer" -> 404.
     */
    private function ambilDataOrder(Request $request, Pesanan $order): void
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);
    }

    /**
     * Ambil milestone pengerjaan beserta jam tiap tahap.
     *
     * @return array<int, array{status: string, label: string, waktu: string}>
     */
    private function ambilMilestonePengerjaan(Pesanan $order): array
    {
        return $order->milestoneDapur()->orderBy('waktu')->get()
            ->map(fn (MilestoneDapur $item) => [
                'status' => $item->status->value,
                'label' => $item->status->label(),
                'waktu' => $item->waktu?->locale('id')->translatedFormat('j M, H.i') ?? '-',
            ])->all();
    }

    /**
     * Ambil foto progres per tahap.
     *
     * @return array<int, array{label: string, waktu: string, foto: ?string}>
     */
    private function ambilFotoProgresPerTahap(Pesanan $order): array
    {
        return $order->milestoneDapur()->orderBy('waktu')->get()
            ->map(fn (MilestoneDapur $item) => [
                'label' => $item->status->label(),
                'waktu' => $item->waktu?->locale('id')->translatedFormat('j M, H.i') ?? '-',
                'foto' => $item->foto_url,
            ])->all();
    }
}
