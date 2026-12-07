<?php

namespace Tests\Feature;

use App\Enums\StatusPengiriman;
use App\Enums\StatusPesanan;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KonfirmasiPengirimanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function pesananDikirim(StatusPengiriman $statusPengiriman): Pesanan
    {
        $pesanan = Pesanan::where('status', 'siap_kirim')->firstOrFail();
        $pesanan->update(['status' => StatusPesanan::Dikirim]);
        $pesanan->pengiriman->update(['status' => $statusPengiriman]);

        return $pesanan;
    }

    public function test_pesanan_belum_bayar_tidak_bisa_dikonfirmasi_tiba(): void
    {
        $pesanan = Pesanan::where('status', 'menunggu_pembayaran')->firstOrFail();

        $this->actingAs(User::findOrFail($pesanan->buyer_id))
            ->post(route('buyer.tiba.konfirmasi', $pesanan))
            ->assertNotFound();

        $this->assertSame(StatusPesanan::MenungguPembayaran, $pesanan->refresh()->status);
    }

    public function test_halaman_bukti_404_selama_kurir_belum_tiba(): void
    {
        $pesanan = $this->pesananDikirim(StatusPengiriman::Berangkat);

        $this->actingAs(User::findOrFail($pesanan->buyer_id))
            ->get(route('buyer.tiba', $pesanan))
            ->assertNotFound();
    }

    public function test_tombol_konfirmasi_tidak_tampil_di_pelacakan_sebelum_kurir_tiba(): void
    {
        $pesanan = $this->pesananDikirim(StatusPengiriman::Berangkat);

        $this->actingAs(User::findOrFail($pesanan->buyer_id))
            ->get(route('buyer.tracking', $pesanan))
            ->assertOk()
            ->assertDontSee(route('buyer.tiba', $pesanan));
    }

    public function test_pesanan_yang_sudah_tiba_menjadi_selesai(): void
    {
        $pesanan = $this->pesananDikirim(StatusPengiriman::Tiba);
        $this->actingAs(User::findOrFail($pesanan->buyer_id));

        $this->get(route('buyer.tiba', $pesanan))->assertOk()->assertSee('Lokasi GPS');
        $this->post(route('buyer.tiba.konfirmasi', $pesanan))
            ->assertRedirect(route('buyer.pesanan.detail', $pesanan));

        $this->assertSame(StatusPesanan::Selesai, $pesanan->refresh()->status);
    }

    public function test_buyer_lain_tidak_boleh_mengonfirmasi(): void
    {
        $pesanan = $this->pesananDikirim(StatusPengiriman::Tiba);

        $this->actingAs(User::factory()->create(['role' => 'buyer']))
            ->post(route('buyer.tiba.konfirmasi', $pesanan))
            ->assertForbidden();

        $this->assertSame(StatusPesanan::Dikirim, $pesanan->refresh()->status);
    }
}
