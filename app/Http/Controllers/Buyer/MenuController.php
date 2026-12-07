<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Support\Keranjang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * BUC-2: Membuat Pesanan Katering Baru (menuController).
 */
class MenuController extends Controller
{
    /**
     * Diagram 1.1.1 ambilDataMenu(): memuat form pemesanan beserta data menu yang dipilih.
     */
    public function ambilDataMenu(Request $request): View|RedirectResponse
    {
        $items = Keranjang::rincian(Keranjang::ambil($request));

        if ($items === []) {
            return redirect()->route('buyer.katalog')->withErrors(['keranjang' => 'Keranjang masih kosong.']);
        }

        $buyer = $request->user();

        return view('buyer.checkout', [
            'items' => $items,
            'total' => collect($items)->sum('subtotal'),
            'porsi' => collect($items)->sum('qty'),
            'buyer' => $buyer,
            'alamat' => $buyer->pesananSebagaiBuyer()->latest('id')->value('alamat_venue') ?? '',
            'tanggal' => now()->addDays(3)->toDateString(),
            'jam' => '11:00',
        ]);
    }
}
