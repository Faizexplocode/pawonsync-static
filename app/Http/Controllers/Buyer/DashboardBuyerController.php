<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\MenuKatering;
use App\Support\PawonSync;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * BUC-0: Melakukan Login, kontrol "Muat Dashboard Buyer".
 *
 * Boundary: Dashboard Buyer (buyer.beranda). Entity: Akun Buyer, Pesanan Aktif, Promo Voucher.
 */
class DashboardBuyerController extends Controller
{
    public function muatDashboardBuyer(Request $request): View
    {
        $buyer = $request->user();
        $pesananAktif = $buyer->pesananAktif();

        return view('buyer.beranda', [
            'buyer' => $buyer,
            'alamat' => $buyer->pesananSebagaiBuyer()->latest('id')->value('alamat_venue'),
            'categories' => config('katalog.kategori'),
            'menus' => MenuKatering::with('seller')->orderByDesc('id')->take(4)->get()
                ->map(fn (MenuKatering $menu) => PawonSync::menuRingkas($menu))->all(),
            'order' => $pesananAktif ? PawonSync::pesananRingkas($pesananAktif) : null,
            'notif' => $buyer->notifikasi()->where('dibaca', false)->count(),
            'promo' => config('katalog.promo'),
            'flashSale' => config('katalog.flash_sale'),
            'flashSaleBerakhir' => gmdate('H:i:s', (int) now()->diffInSeconds(now()->endOfDay())),
        ]);
    }
}
