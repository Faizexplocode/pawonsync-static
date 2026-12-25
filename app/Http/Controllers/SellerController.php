<?php

namespace App\Http\Controllers;

use App\Enums\StatusPesanan;
use App\Models\Pesanan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman pendukung seller di luar use case utama: keuangan, promosi, pengaturan, retur.
 */
class SellerController extends Controller
{
    public function keuangan(Request $request): View
    {
        $seller = $request->user();

        $selesai = $seller->pesananSebagaiSeller()
            ->with('buyer')
            ->where('status', StatusPesanan::Selesai->value)
            ->orderByDesc('tanggal_acara')
            ->get();

        $masuk = (float) $selesai->sum('total_harga');
        $komisi = round($masuk * 0.05, 2);
        $laba = $masuk - $komisi;

        $transactions = $selesai->take(6)->map(fn (Pesanan $order) => [
            'title' => 'Pencairan '.$order->judul(),
            'date' => $order->tanggal_acara?->locale('id')->translatedFormat('j M Y') ?? '-',
            'amount' => (float) $order->total_harga,
            'type' => 'in',
            'status' => 'Masuk',
        ])->values()->all();

        if ($komisi > 0) {
            $transactions[] = [
                'title' => 'Komisi platform 5%',
                'date' => now()->locale('id')->translatedFormat('j M Y'),
                'amount' => -$komisi,
                'type' => 'out',
                'status' => 'Potongan',
            ];
        }

        $bulanan = collect(range(5, 0))->map(function (int $mundur) use ($selesai) {
            $bulan = now()->startOfMonth()->subMonths($mundur);

            return [
                'label' => $bulan->locale('id')->translatedFormat('M'),
                'total' => (float) $selesai
                    ->filter(fn (Pesanan $order) => $order->tanggal_acara?->isSameMonth($bulan))
                    ->sum('total_harga'),
            ];
        })->all();

        return view('seller.keuangan', [
            'seller' => $seller,
            'bulanan' => $bulanan,
            'rataRata' => $selesai->count() > 0 ? $masuk / $selesai->count() : 0,
            'masuk' => $masuk,
            'komisi' => $komisi,
            'laba' => $laba,
            'saldo' => max(0, $laba),
            'transactions' => $transactions,
            'jumlahSelesai' => $selesai->count(),
        ]);
    }

    public function promosi(): View
    {
        return view('seller.promosi');
    }

    public function pengaturan(Request $request): View
    {
        return view('seller.pengaturan', [
            'seller' => $request->user(),
        ]);
    }

    public function updatePengaturan(Request $request): RedirectResponse
    {
        $seller = $request->user();

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$seller->id],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $seller->update(array_filter([
            'nama' => $data['nama'],
            'email' => $data['email'],
            'password' => $data['password'] ?? null,
        ], fn ($value) => $value !== null));

        return back()->with('status', 'Pengaturan toko diperbarui.');
    }

    public function retur(): View
    {
        return view('seller.retur');
    }
}
