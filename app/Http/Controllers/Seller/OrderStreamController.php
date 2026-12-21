<?php

namespace App\Http\Controllers\Seller;

use App\Enums\StatusMilestone;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Models\KalenderKapasitas;
use App\Models\MilestoneDapur;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Models\User;
use App\Support\PawonSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * SUC-1: Melihat Dashboard Analytics, tab Order Stream (OrderStreamController).
 */
class OrderStreamController extends Controller
{
    /**
     * Diagram 2.1.1 ambilOrderStream().
     */
    public function ambilOrderStream(Request $request): View
    {
        $seller = $request->user();
        $tab = (string) $request->query('tab', 'baru');

        // Diagram 2.1.1.2 renderOrderStream(listOrderStream).
        return view('seller.pesanan', [
            'orders' => $this->ambilDaftarOrderStream($seller, $tab),
            'tab' => $tab,
            'jumlahBaru' => $seller->pesananSebagaiSeller()->where('status', StatusPesanan::Dibayar->value)->count(),
        ]);
    }

    /**
     * Diagram 2.1.1.1 ambilDaftarOrderStream (entity Pesanan).
     *
     * @return array<int, array<string, mixed>>
     */
    private function ambilDaftarOrderStream(User $seller, string $tab): array
    {
        $statuses = match ($tab) {
            'diproses' => [StatusPesanan::Dikonfirmasi, StatusPesanan::Diproses],
            'siap' => [StatusPesanan::SiapKirim, StatusPesanan::Dikirim],
            'selesai' => [StatusPesanan::Selesai],
            'batal' => [StatusPesanan::Dibatalkan],
            'semua' => [],
            default => [StatusPesanan::Dibayar],
        };

        $query = $seller->pesananSebagaiSeller()->with(['buyer', 'pengiriman.kurir']);

        if ($statuses !== []) {
            $query->whereIn('status', array_map(fn (StatusPesanan $status) => $status->value, $statuses));
        }

        return $query->orderBy('tanggal_acara')->get()
            ->map(fn (Pesanan $order) => PawonSync::pesananRingkas($order))
            ->all();
    }

    /**
     * Robustness SUC-1 "Ambil Pesanan Masuk": data pesanan, rincian item, status kurir.
     */
    public function ambilDetailPesanan(Request $request, Pesanan $pesanan): View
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

    public function konfirmasiPesanan(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        if ($pesanan->status !== StatusPesanan::Dibayar) {
            return back()->withErrors(['pesanan' => 'Pesanan tidak dalam status menunggu konfirmasi.']);
        }

        DB::transaction(function () use ($pesanan) {
            $pesanan->update(['status' => StatusPesanan::Dikonfirmasi]);
            $pesanan->milestoneDapur()->firstOrCreate(['status' => StatusMilestone::Dikonfirmasi->value], ['waktu' => now()]);

            Notifikasi::kirim($pesanan->buyer_id, $pesanan->id, 'Pesanan '.$pesanan->kode().' dikonfirmasi seller. Dapur mulai menyiapkan pesananmu.');
        });

        return redirect()->route('seller.pesanan.detail', $pesanan)
            ->with('status', 'Pesanan dikonfirmasi dan masuk antrean produksi.');
    }

    public function tolakPesanan(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        if (in_array($pesanan->status, [StatusPesanan::Selesai, StatusPesanan::Dibatalkan], true)) {
            return back()->withErrors(['pesanan' => 'Pesanan ini tidak dapat ditolak.']);
        }

        DB::transaction(function () use ($pesanan) {
            $pesanan->update(['status' => StatusPesanan::Dibatalkan]);

            if ($pesanan->pembayaran()->exists()) {
                $pesanan->pembayaran()->update(['status' => StatusPembayaran::Gagal]);
            }

            KalenderKapasitas::query()
                ->where('seller_id', $pesanan->seller_id)
                ->whereDate('tanggal', $pesanan->tanggal_acara)
                ->update(['terpakai' => DB::raw('greatest(0, terpakai - '.(int) $pesanan->jumlah_porsi.')')]);

            Notifikasi::kirim($pesanan->buyer_id, $pesanan->id, 'Pesanan '.$pesanan->kode().' ditolak seller. Silakan hubungi dapur untuk informasi lanjutan.');
        });

        return redirect()->route('seller.pesanan')
            ->with('status', 'Pesanan ditolak dan pembayaran ditandai gagal.');
    }

    private function pastikanMilik(Request $request, Pesanan $pesanan): void
    {
        abort_unless($pesanan->seller_id === $request->user()->id, 403);
    }
}
