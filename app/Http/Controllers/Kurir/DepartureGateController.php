<?php

namespace App\Http\Controllers\Kurir;

use App\Enums\StatusPengiriman;
use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\Pengiriman;
use App\Support\PawonSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * KUC-2: Melakukan Departure Gate (DepartureGateController).
 */
class DepartureGateController extends Controller
{
    /**
     * Diagram 1: buka halaman Departure Gate.
     */
    public function bukaHalamanDepartureGate(Request $request, Pengiriman $pengiriman): View
    {
        $this->pastikanMilik($request, $pengiriman);

        return view('kurir.departure', [
            'task' => PawonSync::tugas($pengiriman),
            'pengiriman' => $pengiriman,
            'checklist' => [
                ['Jumlah box sesuai ('.$pengiriman->pesanan->jumlah_porsi.')', $pengiriman->status !== StatusPengiriman::Ditugaskan],
                ['Pesanan sudah dikemas seller', (bool) $pengiriman->pesanan->packagingChecklist?->selesai],
                ['Instruksi seller sudah dibaca', true],
                ['Kondisi kendaraan aman', true],
            ],
        ]);
    }

    /**
     * Diagram 2.1: permintaan "Mulai Pengiriman". Memanggil 2.1.1 sampai 2.1.4 berurutan.
     */
    public function mulaiPengirimanDariGate(Request $request, Pengiriman $pengiriman): RedirectResponse
    {
        $this->pastikanMilik($request, $pengiriman);

        if ($pengiriman->status === StatusPengiriman::Berangkat) {
            return redirect()->route('kurir.live', $pengiriman);
        }

        $lokasiAwal = $request->validate([
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ]);

        $this->validasiKesiapan($pengiriman);

        DB::transaction(function () use ($pengiriman, $lokasiAwal) {
            $this->mulaiPengiriman($pengiriman);
            $this->kirimNotifikasiKeberangkatan($pengiriman);
            $this->aktifkanLiveTracking($pengiriman, $lokasiAwal);
        });

        return redirect()->route('kurir.live', $pengiriman)
            ->with('status', 'Perjalanan dimulai.');
    }

    /**
     * Diagram 2.1.1 validasiKesiapan(), termasuk alt 2.2 "Checklist belum lengkap".
     */
    private function validasiKesiapan(Pengiriman $pengiriman): void
    {
        if ($pengiriman->pesanan->status === StatusPesanan::Dibatalkan) {
            throw ValidationException::withMessages(['gate' => 'Pesanan sudah dibatalkan.']);
        }

        if ($pengiriman->status !== StatusPengiriman::Ditugaskan) {
            throw ValidationException::withMessages([
                'gate' => 'Pengiriman berstatus '.$pengiriman->status->label().', tidak bisa diberangkatkan.',
            ]);
        }

        // Diagram 2.1.1.1 cek status packaging checklist.
        if (! $pengiriman->pesanan->packagingChecklist?->selesai) {
            throw ValidationException::withMessages(['gate' => 'Seller belum menandai pesanan selesai di-packing.']);
        }
    }

    /**
     * Diagram 2.1.2 mulaiPengiriman(): ubah status pengiriman dan pesanan.
     */
    private function mulaiPengiriman(Pengiriman $pengiriman): void
    {
        $pengiriman->update([
            'status' => StatusPengiriman::Berangkat,
            'waktu_berangkat' => now(),
        ]);

        if ($pengiriman->pesanan->status === StatusPesanan::SiapKirim) {
            $pengiriman->pesanan->update(['status' => StatusPesanan::Dikirim]);
        }
    }

    /**
     * Diagram 2.1.3 kirimNotifikasiKeberangkatan().
     */
    private function kirimNotifikasiKeberangkatan(Pengiriman $pengiriman): void
    {
        $pesanan = $pengiriman->pesanan;

        Notifikasi::kirim($pesanan->buyer_id, $pesanan->id, 'Kurir '.$pengiriman->kurir->nama.' sudah berangkat menuju '.$pesanan->alamat_venue.'.');
        Notifikasi::kirim($pesanan->seller_id, $pesanan->id, 'Pesanan '.$pesanan->kode().' sudah diambil dan dalam perjalanan.');
    }

    /**
     * Diagram 2.1.4 aktifkanLiveTracking(): simpan lokasi awal kurir kalau GPS perangkat tersedia.
     *
     * @param  array<string, mixed>  $lokasiAwal
     */
    private function aktifkanLiveTracking(Pengiriman $pengiriman, array $lokasiAwal): void
    {
        if (! isset($lokasiAwal['latitude'], $lokasiAwal['longitude'])) {
            return;
        }

        $pengiriman->lokasiKurir()->create([
            'latitude' => $lokasiAwal['latitude'],
            'longitude' => $lokasiAwal['longitude'],
            'waktu' => now(),
        ]);
    }

    private function pastikanMilik(Request $request, Pengiriman $pengiriman): void
    {
        abort_unless($pengiriman->kurir_id === $request->user()->id, 403);
    }
}
