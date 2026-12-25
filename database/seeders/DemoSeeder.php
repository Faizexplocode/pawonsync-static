<?php

namespace Database\Seeders;

use App\Enums\StatusMilestone;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPengiriman;
use App\Enums\StatusPesanan;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Menambah satu pesanan segar untuk tiap use case demo. Tidak menghapus data lama,
 * jadi aman dijalankan lagi setiap selesai latihan:
 * php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    private const PORSI = 50;

    private const TAHAP_MEMASAK = [StatusMilestone::Dikonfirmasi, StatusMilestone::Belanja, StatusMilestone::Memasak];

    public function run(): void
    {
        $this->call(ResepSeeder::class);

        DB::transaction(function () {
            $this->untukPackaging();
            $this->untukDepartureGate();
            $this->untukKonfirmasiTiba();
        });
    }

    /** SUC-5: sedang diproses, baru sebagian box dikemas. */
    private function untukPackaging(): void
    {
        $pesanan = $this->buatPesanan('Demo Packaging, Jl. Raya ITS, Surabaya', StatusPesanan::Diproses);
        $pesanan->packagingChecklist()->create(['selesai' => false, 'jumlah_box' => 30]);
    }

    /** KUC-2: sudah dikemas dan ditugaskan ke kurir, belum berangkat. */
    private function untukDepartureGate(): void
    {
        $pesanan = $this->buatPesanan('Demo Departure, Jl. Kertajaya, Surabaya', StatusPesanan::SiapKirim);
        $pesanan->packagingChecklist()->create(['selesai' => true, 'jumlah_box' => self::PORSI]);
        $pesanan->pengiriman()->create([
            'kurir_id' => $this->akun('kurir')->id,
            'status' => StatusPengiriman::Ditugaskan,
            'eta_menit' => 30,
        ]);
    }

    /** BUC-5: kurir sudah tiba dan mengunggah bukti, menunggu konfirmasi buyer. */
    private function untukKonfirmasiTiba(): void
    {
        $pesanan = $this->buatPesanan('Demo Tiba, Graha ITS Sukolilo, Surabaya', StatusPesanan::Dikirim);
        $pesanan->packagingChecklist()->create(['selesai' => true, 'jumlah_box' => self::PORSI]);

        $pengiriman = $pesanan->pengiriman()->create([
            'kurir_id' => $this->akun('kurir')->id,
            'status' => StatusPengiriman::Tiba,
            'eta_menit' => 30,
            'waktu_berangkat' => now()->subMinutes(35),
        ]);
        $pengiriman->lokasiKurir()->create(['latitude' => -7.2819, 'longitude' => 112.7956, 'waktu' => now()]);
        $pengiriman->buktiSerahTerima()->create(['foto_url' => '/images/menu/tumpeng.jpg', 'waktu' => now()]);
    }

    private function buatPesanan(string $venue, StatusPesanan $status): Pesanan
    {
        $seller = $this->akun('seller');
        $menu = $seller->menuKatering()->firstOrFail();
        $total = (float) $menu->harga * self::PORSI;

        $pesanan = Pesanan::create([
            'buyer_id' => $this->akun('buyer')->id,
            'seller_id' => $seller->id,
            'tanggal_acara' => now()->addDay()->toDateString(),
            'waktu_acara' => '11:00',
            'alamat_venue' => $venue,
            'jumlah_porsi' => self::PORSI,
            'total_harga' => $total,
            'status' => $status,
        ]);

        $pesanan->itemPesanan()->create(['menu_id' => $menu->id, 'qty' => self::PORSI]);
        $pesanan->pembayaran()->create([
            'jumlah' => $total,
            'metode' => 'transfer',
            'status' => StatusPembayaran::Berhasil,
            'waktu_bayar' => now(),
        ]);

        foreach (self::TAHAP_MEMASAK as $tahap) {
            $pesanan->milestoneDapur()->create(['status' => $tahap, 'waktu' => now()]);
        }

        return $pesanan;
    }

    private function akun(string $role): User
    {
        return User::where('email', $role.'@pawonsync.test')->firstOrFail();
    }
}
