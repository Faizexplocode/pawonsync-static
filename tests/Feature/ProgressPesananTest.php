<?php

namespace Tests\Feature;

use App\Enums\StatusPesanan;
use App\Models\Pesanan;
use App\Models\User;
use App\Support\PawonSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgressPesananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function pesanan(StatusPesanan $status): Pesanan
    {
        $buyer = User::where('email', 'buyer@pawonsync.test')->firstOrFail();
        $seller = User::where('email', 'seller@pawonsync.test')->firstOrFail();

        return Pesanan::create([
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'tanggal_acara' => now()->addDays(30)->toDateString(),
            'waktu_acara' => '11:00:00',
            'alamat_venue' => 'Venue Uji Progress',
            'jumlah_porsi' => 40,
            'total_harga' => 1_000_000,
            'status' => $status,
        ]);
    }

    public function test_step_konfirmasi_belum_selesai_saat_baru_dibayar(): void
    {
        $tahapan = PawonSync::tahapan($this->pesanan(StatusPesanan::Dibayar));

        $this->assertFalse($tahapan[0][2]);
        $this->assertFalse($tahapan[1][2]);
    }

    public function test_step_konfirmasi_selesai_saat_status_dikonfirmasi(): void
    {
        $tahapan = PawonSync::tahapan($this->pesanan(StatusPesanan::Dikonfirmasi));

        $this->assertTrue($tahapan[0][2]);
        $this->assertFalse($tahapan[1][2]);
    }

    public function test_step_memasak_selesai_saat_status_diproses(): void
    {
        $tahapan = PawonSync::tahapan($this->pesanan(StatusPesanan::Diproses));

        $this->assertTrue($tahapan[0][2]);
        $this->assertTrue($tahapan[1][2]);
    }

    public function test_milestone_dikonfirmasi_menandai_step_tanpa_menunggu_status(): void
    {
        $pesanan = $this->pesanan(StatusPesanan::Dibayar);

        $pesanan->milestoneDapur()->create([
            'status' => 'dikonfirmasi',
            'waktu' => now(),
        ]);

        $pesanan->load('milestoneDapur');

        $tahapan = PawonSync::tahapan($pesanan);

        $this->assertTrue($tahapan[0][2]);
    }
}
