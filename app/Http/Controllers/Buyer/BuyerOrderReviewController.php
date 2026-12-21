<?php

namespace App\Http\Controllers\Buyer;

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
 * BUC-6: Memberi Rating & Ulasan Performa.
 *
 * Boundary: form_ulasan22 (buyer.ulasan).
 * Entity: orders (Pesanan), reviews (Ulasan).
 */
class BuyerOrderReviewController extends Controller
{
    /**
     * GET /buyer/orders/{order}/review -> showReviewForm().
     */
    public function showReviewForm(Request $request, Pesanan $order): View|RedirectResponse
    {
        $this->ambilDataOrder($request, $order);

        if (! $this->bolehDiulas($order)) {
            return redirect()->route('buyer.pesanan.detail', $order)
                ->withErrors(['ulasan' => 'Pesanan belum selesai atau sudah diulas.']);
        }

        return view('buyer.ulasan', [
            'order' => PawonSync::pesananDetail($order),
        ]);
    }

    /**
     * POST /buyer/orders/{order}/review -> storeOrderReview().
     */
    public function storeOrderReview(Request $request, Pesanan $order): RedirectResponse
    {
        $this->ambilDataOrder($request, $order);

        if (! $this->bolehDiulas($order)) {
            return redirect()->route('buyer.pesanan.detail', $order)
                ->withErrors(['ulasan' => 'Pesanan belum selesai atau sudah diulas.']);
        }

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'komentar' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($order, $data) {
            $order->ulasan()->create([
                'rating' => $data['rating'],
                'komentar' => $data['komentar'] ?? null,
                'waktu' => now(),
            ]);

            Notifikasi::kirim($order->seller_id, $order->id, 'Ulasan baru ('.$data['rating'].' bintang) untuk pesanan '.$order->kode().'.');
        });

        return redirect()->route('buyer.pesanan.detail', $order)
            ->with('status', 'Ulasan berhasil dikirim.');
    }

    private function ambilDataOrder(Request $request, Pesanan $order): void
    {
        abort_unless($order->buyer_id === $request->user()->id, 403);
    }

    /**
     * Cek ulasan pesanan: hanya pesanan selesai yang belum diulas.
     */
    private function bolehDiulas(Pesanan $order): bool
    {
        return $order->status === StatusPesanan::Selesai && ! $order->ulasan()->exists();
    }
}
