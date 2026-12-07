<?php

namespace App\Support;

use App\Models\MenuKatering;
use Illuminate\Http\Request;

class Keranjang
{
    /**
     * @return array{seller_id: int|null, items: array<string, array<string, mixed>>}
     */
    public static function ambil(Request $request): array
    {
        $cart = $request->session()->get('keranjang', ['seller_id' => null, 'items' => []]);

        if (! isset($cart['items'])) {
            $cart = ['seller_id' => null, 'items' => []];
        }

        return $cart;
    }

    /**
     * Melengkapi isi keranjang dengan data menu, paket, opsi, dan harga terkini.
     *
     * @param  array{seller_id: int|null, items: array<string, array<string, mixed>>}  $cart
     * @return array<int, array<string, mixed>>
     */
    public static function rincian(array $cart): array
    {
        return collect($cart['items'])
            ->map(function (array $item, string $key) {
                $menu = MenuKatering::with(['seller', 'paketMenu', 'opsiTambahan'])->find($item['menu_id']);

                if (! $menu) {
                    return null;
                }

                $paket = $menu->paketMenu->firstWhere('id', $item['paket_id']);
                $opsi = $menu->opsiTambahan->whereIn('id', $item['opsi_ids'] ?? []);
                $harga = (float) ($paket?->harga ?? $menu->harga) + (float) $opsi->sum('harga');

                return [
                    'key' => $key,
                    'menu_id' => $menu->id,
                    'menu_nama' => $menu->nama,
                    'seller' => $menu->seller?->nama ?? '-',
                    'paket_id' => $paket?->id,
                    'paket_nama' => $paket?->nama,
                    'opsi_ids' => $opsi->pluck('id')->all(),
                    'opsi_nama' => $opsi->pluck('nama')->all(),
                    'qty' => (int) $item['qty'],
                    'price' => $harga,
                    'subtotal' => $harga * (int) $item['qty'],
                    'photo' => $menu->foto,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
