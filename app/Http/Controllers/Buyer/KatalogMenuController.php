<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\MenuKatering;
use App\Support\PawonSync;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * BUC-1: Eksplorasi & Memilih Menu Katering.
 *
 * Boundary: Halaman Katalog Menu (buyer.katalog), Modal Filter dan Urutkan (buyer.filter),
 * Halaman Detail Menu (buyer.menu). Entity: MenuKatering, PaketMenu, OpsiTambahan, DummyPlate, User (seller).
 */
class KatalogMenuController extends Controller
{
    /**
     * Kontrol "Cari dan Filter Menu".
     */
    public function cariDanFilterMenu(Request $request): View
    {
        $cari = trim((string) $request->query('q', ''));
        $urut = (string) $request->query('urut', 'populer');

        $query = MenuKatering::with('seller');

        if ($cari !== '') {
            $query->whereRaw('lower(nama) like ?', ['%'.strtolower($cari).'%']);
        }

        match ($urut) {
            'murah' => $query->orderBy('harga'),
            'mahal' => $query->orderByDesc('harga'),
            default => $query->orderByDesc('id'),
        };

        return view('buyer.katalog', [
            'menus' => $query->get()->map(fn (MenuKatering $menu) => PawonSync::menuRingkas($menu))->all(),
            'categories' => config('katalog.kategori'),
            'cari' => $cari,
            'urut' => $urut,
        ]);
    }

    /**
     * Boundary "Modal Filter dan Urutkan".
     */
    public function tampilkanFilter(): View
    {
        return view('buyer.filter', [
            'categories' => config('katalog.kategori'),
        ]);
    }

    /**
     * Kontrol "Ambil Detail Menu" + "Tampilkan Standar Porsi" (Dummy Plate gramasi).
     */
    public function ambilDetailMenu(MenuKatering $menu): View
    {
        $menu->loadMissing(['seller', 'paketMenu', 'opsiTambahan', 'dummyPlate']);

        return view('buyer.menu', [
            'menu' => PawonSync::menuDetail($menu),
        ]);
    }
}
