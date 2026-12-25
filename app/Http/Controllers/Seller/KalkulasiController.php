<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\BahanBaku;
use App\Models\KalkulasiBahan;
use App\Models\KomponenResep;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SUC-3: Mengkalkulasi Kebutuhan Bahan Baku.
 *
 * Boundary: HalamanKalkulasiBahan (seller.kalkulasi): Form Kalkulasi dan Hasil Kalkulasi.
 * Entity: Pesanan, MenuKatering [MenuMakanan], KomponenResep [ResepItem], BahanBaku, KalkulasiBahan, DetailKalkulasi.
 */
class KalkulasiController extends Controller
{
    private const RASIO_HPP = 0.32;

    /**
     * 1.1.1 muatHalamanKalkulasi -> 1.1.1.1 renderHalamanAwal.
     */
    public function muatHalamanKalkulasi(Request $request): View
    {
        return view('seller.kalkulasi', $this->dataHalamanAwal($request));
    }

    /**
     * 2.1.1 prosesKalkulasiBahan(tanggalPesanan).
     */
    public function prosesKalkulasiBahan(Request $request): View
    {
        $data = $request->validate(['tanggal' => ['required', 'date']]);
        $seller = $request->user();

        $totalPorsi = $this->ambilTotalPorsiPesanan($seller, $data['tanggal']);

        if ($totalPorsi['total'] === 0) {
            throw ValidationException::withMessages(['tanggal' => 'Tidak ada pesanan untuk tanggal tersebut.']);
        }

        return view('seller.kalkulasi', [
            ...$this->dataHalamanAwal($request),
            'tanggal' => $data['tanggal'],
            'totalPorsiTanggal' => $totalPorsi['total'],
            'hasilKalkulasi' => $this->hitungKebutuhanBahan($seller, $totalPorsi['perMenu']),
        ]);
    }

    /**
     * Robustness "Simpan Hasil": header KalkulasiBahan + rincian DetailKalkulasi.
     */
    public function simpanHasilKalkulasi(Request $request): RedirectResponse
    {
        $data = $request->validate(['tanggal' => ['required', 'date']]);
        $seller = $request->user();
        $totalPorsi = $this->ambilTotalPorsiPesanan($seller, $data['tanggal']);

        if ($totalPorsi['total'] === 0) {
            throw ValidationException::withMessages(['tanggal' => 'Tidak ada pesanan untuk tanggal tersebut.']);
        }

        DB::transaction(function () use ($seller, $data, $totalPorsi) {
            $kalkulasi = KalkulasiBahan::create([
                'seller_id' => $seller->id,
                'tanggal' => $data['tanggal'],
                'total_porsi' => $totalPorsi['total'],
                'waktu' => now(),
            ]);

            foreach ($this->hitungKebutuhanBahan($seller, $totalPorsi['perMenu']) as $baris) {
                $kalkulasi->detailKalkulasi()->create([
                    'bahan_baku_id' => $baris['bahan_baku_id'],
                    'kebutuhan' => $baris['kebutuhan'],
                    'stok_tersedia' => $baris['stok'],
                ]);
            }
        });

        return redirect()->route('seller.kalkulasi')->with('status', 'Hasil kalkulasi bahan disimpan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function dataHalamanAwal(Request $request): array
    {
        $menu = $request->user()->menuKatering()
            ->when($request->input('menu'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->first();

        if (! $menu) {
            return ['menu' => null];
        }

        $menu->load(['dummyPlate', 'paketMenu', 'opsiTambahan']);

        $porsi = max(1, (int) $request->input('porsi', 100));
        $hppPerPorsi = round((float) $menu->harga * self::RASIO_HPP, 2);
        $revenue = (float) $menu->harga * $porsi;

        return [
            'menu' => $menu,
            'porsi' => $porsi,
            'hppPerPorsi' => $hppPerPorsi,
            'totalHpp' => $hppPerPorsi * $porsi,
            'revenue' => $revenue,
            'margin' => $revenue - $hppPerPorsi * $porsi,
            'foodCost' => (int) round(self::RASIO_HPP * 100),
            'marginPersen' => 100 - (int) round(self::RASIO_HPP * 100),
        ];
    }

    /**
     * 2.1.1.1 ambilTotalPorsiPesanan(tanggalPesanan).
     *
     * @return array{total: int, perMenu: array<int, int>}
     */
    private function ambilTotalPorsiPesanan(User $seller, string $tanggal): array
    {
        $perMenu = DB::table('item_pesanan')
            ->join('pesanan', 'pesanan.id', '=', 'item_pesanan.pesanan_id')
            ->where('pesanan.seller_id', $seller->id)
            ->whereDate('pesanan.tanggal_acara', $tanggal)
            ->where('pesanan.status', '!=', 'dibatalkan')
            ->groupBy('item_pesanan.menu_id')
            ->selectRaw('item_pesanan.menu_id, sum(item_pesanan.qty) as porsi')
            ->pluck('porsi', 'menu_id')
            ->map(fn ($porsi) => (int) $porsi)
            ->all();

        return ['total' => array_sum($perMenu), 'perMenu' => $perMenu];
    }

    /**
     * Gabungan langkah 2.1.1.2 dan 2.1.1.3 untuk satu tanggal pesanan.
     *
     * @param  array<int, int>  $porsiPerMenu
     * @return array<int, array{bahan_baku_id: int, nama: string, satuan: string, kebutuhan: float, stok: float, kurang: float}>
     */
    private function hitungKebutuhanBahan(User $seller, array $porsiPerMenu): array
    {
        $kebutuhan = [];

        foreach ($this->ambilStandarResep(array_keys($porsiPerMenu)) as $komponen) {
            $id = $komponen->bahan_baku_id;
            $kebutuhan[$id] = ($kebutuhan[$id] ?? 0) + (float) $komponen->jumlah_per_porsi * $porsiPerMenu[$komponen->menu_id];
        }

        return $this->cekStokBahanTersedia($seller, $kebutuhan);
    }

    /**
     * 2.1.1.2 ambilStandarResep(): KomponenResep [ResepItem] untuk menu yang dipesan.
     *
     * @param  array<int, int>  $menuIds
     * @return Collection<int, KomponenResep>
     */
    private function ambilStandarResep(array $menuIds): Collection
    {
        return KomponenResep::query()->whereIn('menu_id', $menuIds)->get();
    }

    /**
     * 2.1.1.3 cekStokBahanTersedia(): bandingkan kebutuhan dengan stok BahanBaku.
     *
     * @param  array<int, float>  $kebutuhan
     * @return array<int, array{bahan_baku_id: int, nama: string, satuan: string, kebutuhan: float, stok: float, kurang: float}>
     */
    private function cekStokBahanTersedia(User $seller, array $kebutuhan): array
    {
        return BahanBaku::query()->where('seller_id', $seller->id)->whereKey(array_keys($kebutuhan))->orderBy('nama')->get()
            ->map(fn (BahanBaku $bahan) => [
                'bahan_baku_id' => $bahan->id,
                'nama' => $bahan->nama,
                'satuan' => $bahan->satuan,
                'kebutuhan' => round($kebutuhan[$bahan->id], 2),
                'stok' => (float) $bahan->stok,
                'kurang' => max(0, round($kebutuhan[$bahan->id] - (float) $bahan->stok, 2)),
            ])->values()->all();
    }
}
