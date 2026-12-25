<?php

namespace App\Http\Controllers\Kurir;

use App\Enums\StatusPengiriman;
use App\Http\Controllers\Controller;
use App\Models\BuktiSerahTerima;
use App\Models\Notifikasi;
use App\Models\Pengiriman;
use App\Support\PawonSync;
use App\Support\SupabaseStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * KUC-4: Mengunggah Bukti Serah Terima Foto Venue.
 *
 * Boundary: form_upload_bukti_serah_terima (kurir.bukti).
 * Entity: BuktiSerahTerima, Pengiriman, Notifikasi, Pesanan.
 */
class BuktiSerahTerimaController extends Controller
{
    /**
     * 1: Buka form Upload Bukti Serah Terima.
     */
    public function tampilkanFormUpload(Request $request, Pengiriman $pengiriman): View
    {
        $this->pastikanMilik($request, $pengiriman);

        return view('kurir.bukti', [
            'task' => PawonSync::tugas($pengiriman),
            'pengiriman' => $pengiriman,
            'bukti' => $pengiriman->buktiSerahTerima,
        ]);
    }

    /**
     * 2.1: Kirim foto bukti -> 2.1.1 validasiFoto(), 2.1.2 simpanBukti(), 2.1.3 kirimNotifikasiPesananTiba().
     */
    public function unggahBukti(Request $request, Pengiriman $pengiriman): RedirectResponse
    {
        $this->pastikanMilik($request, $pengiriman);

        if ($pengiriman->buktiSerahTerima()->exists()) {
            return redirect()->route('kurir.bukti', $pengiriman)
                ->withErrors(['foto' => 'Bukti serah terima sudah dikirim dan tidak dapat diubah.']);
        }

        if ($pengiriman->status !== StatusPengiriman::Berangkat) {
            throw ValidationException::withMessages([
                'foto' => 'Bukti serah terima hanya bisa diunggah setelah kurir berangkat dari dapur.',
            ]);
        }

        $data = $this->validasiFoto($request, $pengiriman);

        DB::transaction(function () use ($request, $pengiriman, $data) {
            $this->simpanBukti($request, $pengiriman);
            $this->kirimNotifikasiPesananTiba($pengiriman, $data);
        });

        return redirect()->route('kurir.tugas')
            ->with('status', 'Bukti serah terima tersimpan. Tugas selesai.');
    }

    /**
     * 2.1.1 validasiFoto(): cek format dan ukuran foto; alt -> foto tidak valid, upload ulang.
     *
     * @return array{penerima: string, jumlah_box: int, catatan?: string|null}
     */
    private function validasiFoto(Request $request, Pengiriman $pengiriman): array
    {
        return $request->validate([
            'foto' => ['required', 'image', 'max:4096'],
            'penerima' => ['required', 'string', 'max:100'],
            'jumlah_box' => ['required', 'integer', 'min:1', 'max:'.$pengiriman->pesanan->jumlah_porsi],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * 2.1.2 simpanBukti(): save BuktiSerahTerima + ubah status pengiriman.
     */
    private function simpanBukti(Request $request, Pengiriman $pengiriman): void
    {
        BuktiSerahTerima::create([
            'pengiriman_id' => $pengiriman->id,
            'foto_url' => SupabaseStorage::upload($request->file('foto'), 'bukti'),
            'waktu' => now(),
        ]);

        $pengiriman->update(['status' => StatusPengiriman::Tiba]);
    }

    /**
     * 2.1.3 kirimNotifikasiPesananTiba(): save Notifikasi + ubah status pesanan.
     *
     * @param  array{penerima: string, jumlah_box: int, catatan?: string|null}  $data
     */
    private function kirimNotifikasiPesananTiba(Pengiriman $pengiriman, array $data): void
    {
        $pesanan = $pengiriman->pesanan;

        Notifikasi::kirim(
            $pesanan->buyer_id,
            $pesanan->id,
            'Kurir sudah tiba di '.$pesanan->alamat_venue.' dan mengunggah bukti serah terima. Diterima oleh '.$data['penerima'].' ('.$data['jumlah_box'].' box). Konfirmasi penerimaan di aplikasi.',
        );
        Notifikasi::kirim($pesanan->seller_id, $pesanan->id, 'Bukti serah terima pesanan '.$pesanan->kode().' sudah diunggah kurir.');

        if (! empty($data['catatan'])) {
            Notifikasi::kirim($pesanan->buyer_id, $pesanan->id, 'Catatan kurir: '.$data['catatan']);
        }
    }

    private function pastikanMilik(Request $request, Pengiriman $pengiriman): void
    {
        abort_unless($pengiriman->kurir_id === $request->user()->id, 403);
    }
}
