<?php

namespace App\Http\Controllers\Kurir;

use App\Http\Controllers\Controller;
use App\Models\LokasiKurir;
use App\Models\Pengiriman;
use App\Support\PawonSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * KUC-3: Memperbarui Lokasi & Status Perjalanan.
 *
 * Boundary: halaman_live_location_eta (kurir.live). Entity: LokasiKurir, Pengiriman, Pesanan.
 */
class LiveLocationController extends Controller
{
    private const ETA_MINIMUM_MENIT = 1;

    /**
     * 1: Buka halaman Live Location dan ETA.
     */
    public function tampilkanLiveLocation(Request $request, Pengiriman $pengiriman): View
    {
        $this->pastikanMilik($request, $pengiriman);

        return view('kurir.live', [
            'task' => PawonSync::tugas($pengiriman),
            'pengiriman' => $pengiriman,
            'terakhir' => $pengiriman->lokasiTerakhir(),
        ]);
    }

    /**
     * 2.1: Kirim data lokasi kurir -> 2.1.1 rekamLokasi() lalu 2.1.2 hitungEta().
     */
    public function kirimLokasi(Request $request, Pengiriman $pengiriman): RedirectResponse|JsonResponse
    {
        $this->pastikanMilik($request, $pengiriman);

        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lokasi = $this->rekamLokasi($pengiriman, (float) $data['latitude'], (float) $data['longitude']);
        $eta = $this->hitungEta($pengiriman);

        if ($request->expectsJson()) {
            return response()->json([
                'latitude' => (float) $lokasi->latitude,
                'longitude' => (float) $lokasi->longitude,
                'waktu' => $lokasi->waktu?->toIso8601String(),
                'eta_menit' => $eta,
            ]);
        }

        return back()->with('status', 'Lokasi terbaru tersimpan.');
    }

    /**
     * 2.1.1 rekamLokasi(): save lokasi terkini kurir (LokasiKurir).
     */
    private function rekamLokasi(Pengiriman $pengiriman, float $latitude, float $longitude): LokasiKurir
    {
        return LokasiKurir::create([
            'pengiriman_id' => $pengiriman->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'waktu' => now(),
        ]);
    }

    /**
     * 2.1.2 hitungEta(): sisa ETA dari ETA awal pengiriman dikurangi lama perjalanan.
     */
    private function hitungEta(Pengiriman $pengiriman): ?int
    {
        if ($pengiriman->eta_menit === null || $pengiriman->waktu_berangkat === null) {
            return $pengiriman->eta_menit;
        }

        $berjalan = (int) $pengiriman->waktu_berangkat->diffInMinutes(now());
        $sisa = max(self::ETA_MINIMUM_MENIT, $pengiriman->eta_menit - $berjalan);

        return $sisa;
    }

    private function pastikanMilik(Request $request, Pengiriman $pengiriman): void
    {
        abort_unless($pengiriman->kurir_id === $request->user()->id, 403);
    }
}
