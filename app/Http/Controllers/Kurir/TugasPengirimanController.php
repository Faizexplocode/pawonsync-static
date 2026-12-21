<?php

namespace App\Http\Controllers\Kurir;

use App\Enums\StatusPengiriman;
use App\Http\Controllers\Controller;
use App\Models\Pengiriman;
use App\Support\PawonSync;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * KUC-0 (Muat Dashboard Kurir) dan KUC-1: Melihat Daftar & Detail Tugas Pengiriman.
 *
 * Boundary: Dashboard Kurir (kurir.beranda), daftar_tugas_pengiriman (kurir.tugas),
 * detail_tugas_pengiriman (kurir.tugas-detail). Entity: Kurir, Pengiriman, Pesanan, ItemPesanan, PackagingChecklist.
 */
class TugasPengirimanController extends Controller
{
    /**
     * KUC-0 kontrol "Muat Dashboard Kurir".
     */
    public function muatDashboardKurir(Request $request): View
    {
        $tasks = $this->ambilPengirimanMilikKurir($request)
            ->whereIn('status', $this->statusAktif())
            ->orderBy('id')
            ->get()
            ->map(fn (Pengiriman $pengiriman) => PawonSync::tugas($pengiriman))
            ->all();

        return view('kurir.beranda', [
            'courier' => $request->user(),
            'tasks' => $tasks,
            'active' => $tasks[0] ?? null,
            'jumlahHariIni' => count($tasks),
            'totalMuatan' => collect($tasks)->sum(fn (array $task) => (int) str_replace(' box', '', $task['load'])),
        ]);
    }

    /**
     * 1.1.1 daftarTugas() (ambilDaftarTugasKurir).
     */
    public function daftarTugas(Request $request): View
    {
        $tab = (string) $request->query('tab', 'aktif');

        $statuses = match ($tab) {
            'selesai' => [StatusPengiriman::Tiba->value],
            'batal' => [StatusPengiriman::Dibatalkan->value],
            default => $this->statusAktif(),
        };

        $tasks = $this->ambilPengirimanMilikKurir($request)
            ->whereIn('status', $statuses)
            ->orderBy('id')
            ->get()
            ->map(fn (Pengiriman $pengiriman) => PawonSync::tugas($pengiriman))
            ->all();

        return view('kurir.tugas', [
            'tasks' => $tasks,
            'tab' => $tab,
            'jumlahAktif' => $request->user()->pengirimanSebagaiKurir()->whereIn('status', $this->statusAktif())->count(),
        ]);
    }

    /**
     * 2.1.1 detailTugas($id) (ambilDetailTugas): pengiriman, pesanan, item pesanan, packaging checklist.
     */
    public function detailTugas(Request $request, Pengiriman $pengiriman): View
    {
        abort_unless($pengiriman->kurir_id === $request->user()->id, 403);

        $pengiriman->loadMissing(['pesanan.itemPesanan.menu', 'pesanan.packagingChecklist']);

        return view('kurir.tugas-detail', [
            'task' => PawonSync::tugas($pengiriman),
            'pengiriman' => $pengiriman,
            'items' => $pengiriman->pesanan->itemPesanan,
            'packaging' => $pengiriman->pesanan->packagingChecklist,
            'steps' => PawonSync::tahapanTugas($pengiriman),
        ]);
    }

    /**
     * 1.1.1.1 Cari data kurir + 1.1.1.2 Ambil daftar pengiriman milik kurir.
     *
     * @return HasMany<Pengiriman>
     */
    private function ambilPengirimanMilikKurir(Request $request): HasMany
    {
        return $request->user()->pengirimanSebagaiKurir()
            ->with(['pesanan.buyer', 'pesanan.seller', 'pesanan.packagingChecklist']);
    }

    /**
     * @return array<int, string>
     */
    private function statusAktif(): array
    {
        return [StatusPengiriman::Ditugaskan->value, StatusPengiriman::Berangkat->value];
    }
}
