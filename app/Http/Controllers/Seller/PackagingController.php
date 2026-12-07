<?php

namespace App\Http\Controllers\Seller;

use App\Enums\StatusMilestone;
use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Models\MilestoneDapur;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Support\PawonSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SUC-5: Memeriksa Packaging Checklist (PackagingController).
 */
class PackagingController extends Controller
{
    /**
     * Diagram 1.1 getDetailPesanan(pesananId).
     */
    public function getDetailPesanan(Request $request, Pesanan $pesanan): View
    {
        $this->pastikanMilik($request, $pesanan);

        $detail = PawonSync::pesananDetail($pesanan);
        $detail['milestones'] = $pesanan->milestoneDapur->map(fn (MilestoneDapur $item) => [
            'status' => $item->status,
            'label' => $item->status->label(),
            'waktu' => $item->waktu?->locale('id')->translatedFormat('j M, H.i') ?? '-',
        ])->all();

        return view('seller.pesanan-detail', [
            'order' => $detail,
            'pesanan' => $pesanan,
        ]);
    }

    /**
     * Diagram 2.1.1 getPackagingData(pesananId).
     */
    public function getPackagingData(Request $request, Pesanan $pesanan): View
    {
        $this->pastikanMilik($request, $pesanan);

        // Diagram 2.1.2 findByPesananId: halaman ini hanya membaca, belum menyimpan apa pun.
        $packaging = $pesanan->packagingChecklist()->firstOrNew([], ['selesai' => false, 'jumlah_box' => 0]);

        return view('seller.packaging', [
            'order' => PawonSync::pesananDetail($pesanan),
            'pesanan' => $pesanan,
            'packaging' => $packaging,
            'persen' => $packaging->persen(),
        ]);
    }

    /**
     * Diagram 4.1 simpanChecklist(pesananId, selesai, jumlahBox).
     */
    public function simpanChecklist(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        $total = $this->getTotalItem($pesanan);

        $data = $request->validate([
            'jumlah_box' => ['required', 'integer', 'min:0', 'max:'.$total],
            'selesai' => ['nullable', 'boolean'],
        ]);

        $jumlahBox = (int) $data['jumlah_box'];
        $selesai = $request->boolean('selesai');

        if ($selesai) {
            $this->pastikanBolehSelesai($pesanan, $jumlahBox, $total);
        }

        DB::transaction(function () use ($pesanan, $jumlahBox, $selesai) {
            // Diagram 4.2 save(pesananId, selesai, jumlahBox).
            $pesanan->packagingChecklist()->updateOrCreate([], [
                'jumlah_box' => $jumlahBox,
                'selesai' => $selesai,
            ]);

            if ($selesai) {
                $this->tandaiSiapKirim($pesanan);
            }
        });

        if (! $selesai) {
            return redirect()->route('seller.packaging', $pesanan)
                ->with('status', 'Progres packaging disimpan: '.$jumlahBox.' dari '.$total.' box.');
        }

        return redirect()->route('seller.kurir', $pesanan)
            ->with('status', 'Packaging siap. Pesanan bisa ditugaskan ke kurir.');
    }

    /**
     * Diagram 4.1.1 getTotalItem(pesananId) ke entity ItemPesanan.
     */
    private function getTotalItem(Pesanan $pesanan): int
    {
        return (int) $pesanan->itemPesanan()->sum('qty');
    }

    /**
     * Diagram alt "Item atau box belum lengkap": 4.3 Validasi gagal.
     */
    private function pastikanBolehSelesai(Pesanan $pesanan, int $jumlahBox, int $total): void
    {
        if (! in_array($pesanan->status, [StatusPesanan::Diproses, StatusPesanan::SiapKirim], true)) {
            throw ValidationException::withMessages([
                'selesai' => 'Pesanan belum berada di tahap produksi.',
            ]);
        }

        if ($jumlahBox < $total) {
            throw ValidationException::withMessages([
                'jumlah_box' => 'Box belum lengkap: '.$jumlahBox.' dari '.$total.'. Kurang '.($total - $jumlahBox).' box.',
            ]);
        }
    }

    private function tandaiSiapKirim(Pesanan $pesanan): void
    {
        if ($pesanan->status !== StatusPesanan::Diproses) {
            return;
        }

        $pesanan->update(['status' => StatusPesanan::SiapKirim]);

        $pesanan->milestoneDapur()->firstOrCreate(
            ['status' => StatusMilestone::SiapKirim->value],
            ['waktu' => now()],
        );

        Notifikasi::kirim($pesanan->buyer_id, $pesanan->id, 'Pesanan '.$pesanan->kode().' sudah selesai di-packing dan siap dikirim.');
    }

    private function pastikanMilik(Request $request, Pesanan $pesanan): void
    {
        abort_unless($pesanan->seller_id === $request->user()->id, 403);
    }
}
