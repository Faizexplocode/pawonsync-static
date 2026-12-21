<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\BahanBaku;
use App\Models\MenuKatering;
use App\Support\PawonSync;
use App\Support\SupabaseStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * SUC-2: Mengelola Katalog Menu & Standarisasi Porsi (Dummy Plate).
 *
 * Boundary: HalamanKatalogMenu (seller.katalog), HalamanFormMenu (seller.menu-form).
 * Entity: MenuKatering [MenuMakanan], PaketMenu, DummyPlate, KomponenResep [ResepItem], BahanBaku.
 */
class MenuController extends Controller
{
    /**
     * 1.1.1 kelolaKatalogMenu() -> 1.1.1.1 ambilDaftarMenu.
     */
    public function kelolaKatalogMenu(Request $request): View
    {
        $menus = $this->ambilDaftarMenu($request);
        $rating = collect($menus)->avg('rating') ?: 0;

        return view('seller.katalog', [
            'menus' => $menus,
            'total' => count($menus),
            'rating' => round((float) $rating, 1),
            'terjual' => array_sum(array_column($menus, 'sold')),
        ]);
    }

    /**
     * Boundary HalamanFormMenu (Form Menu & Dummy Plate).
     */
    public function tampilkanFormMenu(Request $request, ?MenuKatering $menu = null): View
    {
        if ($menu) {
            $this->pastikanMilikMenu($request, $menu);
            $menu->load(['paketMenu', 'opsiTambahan', 'dummyPlate', 'komponenResep.bahanBaku']);
        }

        return view('seller.menu-form', [
            'menu' => $menu,
            'paket' => $menu?->paketMenu ?? collect(),
            'opsi' => $menu?->opsiTambahan ?? collect(),
            'plate' => $menu?->dummyPlate,
            'resep' => $menu?->komponenResep ?? collect(),
        ]);
    }

    /**
     * 2.1.1 simpanMenuLengkap(dataMenu, dataDummyPlate, dataResep).
     */
    public function simpanMenuLengkap(Request $request, ?MenuKatering $menu = null): RedirectResponse
    {
        if ($menu) {
            $this->pastikanMilikMenu($request, $menu);
        }

        $data = $this->validasiInputData($request);

        $menu = DB::transaction(function () use ($request, $menu, $data) {
            $menu = $this->simpanMenu($request, $menu, $data);
            $this->simpanDummyPlate($menu, $data);
            $this->simpanResep($request, $menu, $data);

            return $menu;
        });

        return redirect()->route('seller.katalog')
            ->with('status', 'Menu '.$menu->nama.' berhasil disimpan.');
    }

    public function hapusMenu(Request $request, MenuKatering $menu): RedirectResponse
    {
        $this->pastikanMilikMenu($request, $menu);

        $menu->delete();

        return redirect()->route('seller.katalog')->with('status', 'Menu dihapus.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function ambilDaftarMenu(Request $request): array
    {
        return $request->user()->menuKatering()
            ->withCount(['itemPesanan as terjual' => fn ($query) => $query->selectRaw('coalesce(sum(qty), 0)')])
            ->orderByDesc('id')
            ->get()
            ->map(fn (MenuKatering $menu) => [...PawonSync::menuRingkas($menu), 'sold' => (int) $menu->terjual])
            ->all();
    }

    /**
     * 2.1.1.1 validasiInputData(data); alt Tidak Valid -> showErrorMessage.
     *
     * @return array<string, mixed>
     */
    private function validasiInputData(Request $request): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'harga' => ['required', 'numeric', 'min:0'],
            'foto' => ['nullable', 'image', 'max:4096'],
            'paket_nama' => ['nullable', 'array'],
            'paket_nama.*' => ['nullable', 'string', 'max:150'],
            'paket_harga' => ['nullable', 'array'],
            'paket_harga.*' => ['nullable', 'numeric', 'min:0'],
            'opsi_nama' => ['nullable', 'array'],
            'opsi_nama.*' => ['nullable', 'string', 'max:150'],
            'opsi_harga' => ['nullable', 'array'],
            'opsi_harga.*' => ['nullable', 'numeric', 'min:0'],
            'gramasi' => ['nullable', 'numeric', 'min:0'],
            'plate_deskripsi' => ['nullable', 'string', 'max:1000'],
            'resep_bahan' => ['nullable', 'array'],
            'resep_bahan.*' => ['nullable', 'string', 'max:150'],
            'resep_jumlah' => ['nullable', 'array'],
            'resep_jumlah.*' => ['nullable', 'numeric', 'min:0'],
            'resep_satuan' => ['nullable', 'array'],
            'resep_satuan.*' => ['nullable', 'string', 'max:20'],
        ]);
    }

    /**
     * 2.1.1.2 simpanMenu(dataMenu) -> menuId, termasuk variasi PaketMenu dan OpsiTambahan.
     *
     * @param  array<string, mixed>  $data
     */
    private function simpanMenu(Request $request, ?MenuKatering $menu, array $data): MenuKatering
    {
        $foto = $request->hasFile('foto')
            ? SupabaseStorage::upload($request->file('foto'), 'menu')
            : $menu?->foto;

        $menu ??= new MenuKatering(['seller_id' => $request->user()->id]);

        $menu->fill([
            'seller_id' => $request->user()->id,
            'nama' => $data['nama'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'harga' => $data['harga'],
            'foto' => $foto,
        ])->save();

        $menu->paketMenu()->delete();
        foreach ($data['paket_nama'] ?? [] as $index => $nama) {
            if (trim((string) $nama) !== '') {
                $menu->paketMenu()->create(['nama' => $nama, 'harga' => $data['paket_harga'][$index] ?? $data['harga']]);
            }
        }

        $menu->opsiTambahan()->delete();
        foreach ($data['opsi_nama'] ?? [] as $index => $nama) {
            if (trim((string) $nama) !== '') {
                $menu->opsiTambahan()->create(['nama' => $nama, 'harga' => $data['opsi_harga'][$index] ?? 0]);
            }
        }

        return $menu;
    }

    /**
     * 2.1.1.3 simpanDummyPlate(menuId, foto, deskripsi).
     *
     * @param  array<string, mixed>  $data
     */
    private function simpanDummyPlate(MenuKatering $menu, array $data): void
    {
        if (empty($data['gramasi']) && empty($data['plate_deskripsi'])) {
            return;
        }

        $menu->dummyPlate()->updateOrCreate([], [
            'gramasi' => $data['gramasi'] ?? null,
            'deskripsi' => $data['plate_deskripsi'] ?? null,
        ]);
    }

    /**
     * 2.1.1.4 simpanResep(menuId, items): KomponenResep yang dihubungkan ke BahanBaku.
     *
     * @param  array<string, mixed>  $data
     */
    private function simpanResep(Request $request, MenuKatering $menu, array $data): void
    {
        if (! array_key_exists('resep_bahan', $data)) {
            return;
        }

        $menu->komponenResep()->delete();

        foreach ($data['resep_bahan'] ?? [] as $index => $namaBahan) {
            $jumlah = (float) ($data['resep_jumlah'][$index] ?? 0);

            if (trim((string) $namaBahan) === '' || $jumlah <= 0) {
                continue;
            }

            $bahan = BahanBaku::firstOrCreate(
                ['seller_id' => $request->user()->id, 'nama' => trim((string) $namaBahan)],
                ['satuan' => $data['resep_satuan'][$index] ?? 'gram', 'stok' => 0],
            );

            $menu->komponenResep()->create(['bahan_baku_id' => $bahan->id, 'jumlah_per_porsi' => $jumlah]);
        }
    }

    private function pastikanMilikMenu(Request $request, MenuKatering $menu): void
    {
        abort_unless($menu->seller_id === $request->user()->id, 403);
    }
}
