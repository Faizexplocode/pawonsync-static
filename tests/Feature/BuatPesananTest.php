<?php

namespace Tests\Feature;

use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuatPesananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_halaman_konfirmasi_mengarahkan_ke_pembayaran_kalau_belum_bayar(): void
    {
        $pesanan = Pesanan::where('status', 'menunggu_pembayaran')->firstOrFail();

        $this->actingAs(User::findOrFail($pesanan->buyer_id))
            ->get(route('buyer.konfirmasi', $pesanan))
            ->assertRedirect(route('buyer.pembayaran', $pesanan));
    }
}
