<?php

namespace App\Http\Controllers\Seller;

use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Models\MenuKatering;
use App\Models\MilestoneDapur;
use App\Models\Pesanan;
use App\Models\User;
use App\Support\PawonSync;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * SUC-1: Melihat Dashboard Analytics (DashboardController).
 */
class DashboardController extends Controller
{
    private const JUMLAH_HARI_GRAFIK = 7;

    /**
     * Diagram 1.1.1 muatDashboardAnalytics.
     */
    public function muatDashboardAnalytics(Request $request): View
    {
        $seller = $this->verifikasiSesiSeller($request);

        $ringkasan = $this->ambilRingkasanPesanan($seller);
        $statistik = $this->ambilStatistikPenjualan($seller);
        $antrian = $this->ambilAntrianHariIni($seller);

        // Diagram 1.1.1.5 renderDashboard(data pesanan, data statistik, data antrian).
        return view('seller.dashboard', [
            'seller' => $seller,
            'stats' => [...$ringkasan, ...$statistik['angka']],
            'orders' => $antrian,
            'menus' => $statistik['menus'],
            'bars' => $statistik['bars'],
            'days' => $statistik['days'],
            'omzetMingguIni' => $statistik['omzetMingguIni'],
            'fotoUtama' => collect($statistik['menus'])->pluck('photo')->filter()->first() ?? '/images/menu/tumpeng.jpg',
        ]);
    }

    /**
     * Diagram 1.1.1.1 verifikasiSesiSeller (entity AkunSeller).
     */
    private function verifikasiSesiSeller(Request $request): User
    {
        $seller = $request->user();

        abort_unless($seller?->isSeller(), 403);

        return $seller;
    }

    /**
     * Diagram 1.1.1.2 ambilRingkasanPesanan (entity Pesanan).
     *
     * @return array<string, int>
     */
    private function ambilRingkasanPesanan(User $seller): array
    {
        $jumlah = fn (array $status) => $seller->pesananSebagaiSeller()->whereIn('status', $status);
        $baru = $jumlah([StatusPesanan::Dibayar->value])->count();

        return [
            'baru' => $baru,
            'perlu_konfirmasi' => $baru,
            'kirim_hari_ini' => $jumlah([StatusPesanan::SiapKirim->value, StatusPesanan::Dikirim->value])
                ->whereDate('tanggal_acara', now()->toDateString())
                ->count(),
            'perlu_update' => $jumlah([StatusPesanan::Dikonfirmasi->value, StatusPesanan::Diproses->value])->count(),
        ];
    }

    /**
     * Diagram 1.1.1.3 ambilStatistikPenjualan (entity StatistikPenjualan, dihitung dari pesanan dan ulasan).
     *
     * @return array{angka: array<string, int|float>, menus: array<int, array<string, mixed>>, bars: array<int, int>, days: array<int, string>, omzetMingguIni: float}
     */
    private function ambilStatistikPenjualan(User $seller): array
    {
        $omzetPada = fn (string $tanggal) => (float) $seller->pesananSebagaiSeller()
            ->whereDate('tanggal_acara', $tanggal)
            ->where('status', StatusPesanan::Selesai->value)
            ->sum('total_harga');

        $tanggalGrafik = collect(range(self::JUMLAH_HARI_GRAFIK - 1, 0))->map(fn (int $mundur) => now()->subDays($mundur));
        $omzetHarian = $tanggalGrafik->map(fn ($tanggal) => $omzetPada($tanggal->toDateString()))->all();
        $maks = max(1, max($omzetHarian));
        $rating = PawonSync::ratingSeller($seller->id);

        return [
            'angka' => [
                'omzet_hari_ini' => $omzetPada(now()->toDateString()),
                'porsi_bulan_ini' => (int) $seller->pesananSebagaiSeller()
                    ->whereMonth('tanggal_acara', now()->month)
                    ->whereYear('tanggal_acara', now()->year)
                    ->sum('jumlah_porsi'),
                'rating' => $rating['rating'],
                'reviews' => $rating['reviews'],
            ],
            'menus' => $this->menuTerlaris($seller),
            'bars' => array_map(fn (float $total) => max(6, (int) round($total / $maks * 100)), $omzetHarian),
            'days' => $tanggalGrafik
                ->map(fn ($tanggal) => $tanggal->isToday() ? 'Hari ini' : $tanggal->locale('id')->translatedFormat('D'))
                ->all(),
            'omzetMingguIni' => array_sum($omzetHarian),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function menuTerlaris(User $seller): array
    {
        return $seller->menuKatering()
            ->withCount(['itemPesanan as terjual' => fn ($query) => $query->selectRaw('coalesce(sum(qty), 0)')])
            ->orderByDesc('terjual')
            ->take(3)
            ->get()
            ->map(fn (MenuKatering $menu) => [...PawonSync::menuRingkas($menu), 'sold' => (int) $menu->terjual])
            ->all();
    }

    /**
     * Diagram 1.1.1.4 ambilAntrianHariIni(): pesanan aktif terdekat beserta tahap dapurnya (entity MilestoneDapur).
     *
     * @return array<int, array<string, mixed>>
     */
    private function ambilAntrianHariIni(User $seller): array
    {
        $pesanan = $seller->pesananSebagaiSeller()
            ->with(['buyer', 'pengiriman'])
            ->whereNotIn('status', [StatusPesanan::Selesai->value, StatusPesanan::Dibatalkan->value])
            ->orderBy('tanggal_acara')
            ->take(4)
            ->get();

        /** @var Collection<int, Collection<int, MilestoneDapur>> $milestones */
        $milestones = MilestoneDapur::query()
            ->whereIn('pesanan_id', $pesanan->pluck('id'))
            ->orderBy('waktu')
            ->get()
            ->groupBy('pesanan_id');

        return $pesanan->map(function (Pesanan $order) use ($milestones) {
            $tahap = $milestones->get($order->id)?->last()?->status->label() ?? 'Belum mulai';

            return [...PawonSync::pesananRingkas($order), 'detail' => $order->jumlah_porsi.' porsi · '.$tahap];
        })->all();
    }
}
