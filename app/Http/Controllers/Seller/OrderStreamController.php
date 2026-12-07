<?php

namespace App\Http\Controllers\Seller;

use App\Enums\StatusPesanan;
use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Models\User;
use App\Support\PawonSync;
use Illuminate\Http\Request;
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
}
