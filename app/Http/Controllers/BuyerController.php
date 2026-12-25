<?php

namespace App\Http\Controllers;

use App\Enums\StatusPesanan;
use App\Models\MenuKatering;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Support\Keranjang;
use App\Support\PawonSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Keranjang, daftar pesanan, notifikasi, dan profil buyer (pendukung BUC-1 dan BUC-2).
 */
class BuyerController extends Controller
{
    public function keranjang(Request $request): View
    {
        $cart = Keranjang::ambil($request);
        $items = Keranjang::rincian($cart);

        return view('buyer.keranjang', [
            'items' => $items,
            'total' => collect($items)->sum('subtotal'),
            'porsi' => collect($items)->sum('qty'),
            'kosong' => $items === [],
        ]);
    }

    /**
     * BUC-1 kontrol "Pilih Paket dan Opsi Tambahan" (PaketMenu, OpsiTambahan).
     */
    public function pilihPaketDanOpsiTambahan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'menu_id' => ['required', 'integer', 'exists:menu_katering,id'],
            'paket_id' => ['nullable', 'integer', 'exists:paket_menu,id'],
            'opsi_ids' => ['nullable', 'array'],
            'opsi_ids.*' => ['integer', 'exists:opsi_tambahan,id'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        $menu = MenuKatering::with(['paketMenu', 'opsiTambahan'])->findOrFail($data['menu_id']);
        $min = (int) config('katalog.min_porsi', 30);

        if ($data['qty'] < $min) {
            throw ValidationException::withMessages([
                'qty' => 'Minimal pemesanan '.$min.' porsi.',
            ]);
        }

        $paketId = $data['paket_id'] ?? null;
        if ($paketId !== null && ! $menu->paketMenu->contains('id', $paketId)) {
            throw ValidationException::withMessages(['paket_id' => 'Paket tidak tersedia untuk menu ini.']);
        }

        $opsiIds = collect($data['opsi_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values();
        if ($opsiIds->diff($menu->opsiTambahan->pluck('id'))->isNotEmpty()) {
            throw ValidationException::withMessages(['opsi_ids' => 'Opsi tambahan tidak sesuai menu.']);
        }

        $cart = Keranjang::ambil($request);

        if ($cart['seller_id'] !== null && $cart['seller_id'] !== $menu->seller_id) {
            $cart = ['seller_id' => $menu->seller_id, 'items' => []];
        }

        $cart['seller_id'] = $menu->seller_id;
        $key = $this->kunciItem($menu->id, $paketId, $opsiIds->all());

        if (isset($cart['items'][$key])) {
            $cart['items'][$key]['qty'] += $data['qty'];
        } else {
            $cart['items'][$key] = [
                'menu_id' => $menu->id,
                'paket_id' => $paketId,
                'opsi_ids' => $opsiIds->all(),
                'qty' => $data['qty'],
            ];
        }

        $request->session()->put('keranjang', $cart);

        if ($request->boolean('beli')) {
            return redirect()->route('buyer.checkout');
        }

        return redirect()->route('buyer.keranjang')->with('status', $menu->nama.' ditambahkan ke keranjang.');
    }

    public function updateKeranjang(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        $cart = Keranjang::ambil($request);

        if (! isset($cart['items'][$data['key']])) {
            return back()->withErrors(['keranjang' => 'Item tidak ditemukan di keranjang.']);
        }

        $min = (int) config('katalog.min_porsi', 30);

        if ($data['qty'] < $min) {
            throw ValidationException::withMessages([
                'qty' => 'Minimal pemesanan '.$min.' porsi.',
            ]);
        }

        $cart['items'][$data['key']]['qty'] = $data['qty'];
        $request->session()->put('keranjang', $cart);

        return back()->with('status', 'Jumlah porsi diperbarui.');
    }

    public function hapusKeranjang(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string'],
        ]);

        $cart = Keranjang::ambil($request);
        unset($cart['items'][$data['key']]);

        if ($cart['items'] === []) {
            $cart = ['seller_id' => null, 'items' => []];
        }

        $request->session()->put('keranjang', $cart);

        return back()->with('status', 'Item dihapus dari keranjang.');
    }

    public function pesanan(Request $request): View
    {
        $buyer = $request->user();
        $tab = (string) $request->query('tab', 'aktif');

        $query = $buyer->pesananSebagaiBuyer()->with(['pengiriman.kurir']);

        match ($tab) {
            'selesai' => $query->where('status', StatusPesanan::Selesai->value),
            'batal' => $query->where('status', StatusPesanan::Dibatalkan->value),
            default => $query->whereNotIn('status', [StatusPesanan::Selesai->value, StatusPesanan::Dibatalkan->value]),
        };

        $orders = $query->orderByDesc('tanggal_acara')->get()
            ->map(fn (Pesanan $order) => PawonSync::pesananRingkas($order))
            ->all();

        return view('buyer.pesanan', [
            'orders' => $orders,
            'tab' => $tab,
            'jumlahAktif' => $buyer->pesananSebagaiBuyer()->whereNotIn('status', [StatusPesanan::Selesai->value, StatusPesanan::Dibatalkan->value])->count(),
        ]);
    }

    public function notifikasi(Request $request): View
    {
        $notifikasi = $request->user()->notifikasi()
            ->orderByDesc('waktu')
            ->get()
            ->map(fn (Notifikasi $item) => PawonSync::notifikasi($item))
            ->all();

        return view('buyer.notifikasi', [
            'notifications' => $notifikasi,
            'belumDibaca' => collect($notifikasi)->where('unread', true)->count(),
        ]);
    }

    public function tandaiNotifikasi(Request $request): RedirectResponse
    {
        $request->user()->notifikasi()->where('dibaca', false)->update(['dibaca' => true]);

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function profil(Request $request): View
    {
        $buyer = $request->user();

        return view('buyer.profil', [
            'buyer' => $buyer,
            'jumlahPesanan' => $buyer->pesananSebagaiBuyer()->count(),
            'jumlahUlasan' => $buyer->pesananSebagaiBuyer()->whereHas('ulasan')->count(),
        ]);
    }

    public function updateProfil(Request $request): RedirectResponse
    {
        $buyer = $request->user();

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$buyer->id],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $buyer->update(array_filter([
            'nama' => $data['nama'],
            'email' => $data['email'],
            'password' => $data['password'] ?? null,
        ], fn ($value) => $value !== null));

        return back()->with('status', 'Profil berhasil diperbarui.');
    }

    /**
     * @param  array<int, int>  $opsiIds
     */
    private function kunciItem(int $menuId, ?int $paketId, array $opsiIds): string
    {
        sort($opsiIds);

        return $menuId.'-'.($paketId ?? '0').'-'.implode(',', $opsiIds);
    }
}
