<?php

namespace Tests\Feature;

use App\Enums\StatusPengiriman;
use App\Enums\StatusPesanan;
use App\Models\Pengiriman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartureGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function pengirimanDitugaskan(): Pengiriman
    {
        $pengiriman = Pengiriman::where('status', 'ditugaskan')->firstOrFail();
        $this->actingAs(User::findOrFail($pengiriman->kurir_id));

        return $pengiriman;
    }

    public function test_pengiriman_yang_sudah_tiba_tidak_bisa_berangkat_lagi(): void
    {
        $pengiriman = $this->pengirimanDitugaskan();
        $pengiriman->update(['status' => StatusPengiriman::Tiba]);

        $this->post(route('kurir.departure.mulai', $pengiriman))->assertSessionHasErrors('gate');

        $this->assertSame(StatusPengiriman::Tiba, $pengiriman->refresh()->status);
    }

    public function test_pesanan_yang_dibatalkan_tidak_bisa_diberangkatkan(): void
    {
        $pengiriman = $this->pengirimanDitugaskan();
        $pengiriman->pesanan->update(['status' => StatusPesanan::Dibatalkan]);

        $this->post(route('kurir.departure.mulai', $pengiriman))->assertSessionHasErrors('gate');

        $this->assertSame(StatusPengiriman::Ditugaskan, $pengiriman->refresh()->status);
    }

    public function test_checklist_belum_lengkap_menahan_keberangkatan(): void
    {
        $pengiriman = $this->pengirimanDitugaskan();
        $pengiriman->pesanan->packagingChecklist->update(['selesai' => false]);

        $this->post(route('kurir.departure.mulai', $pengiriman))->assertSessionHasErrors('gate');

        $this->assertSame(StatusPengiriman::Ditugaskan, $pengiriman->refresh()->status);
    }

    public function test_berangkat_mengubah_status_dan_menyimpan_lokasi_awal(): void
    {
        $pengiriman = $this->pengirimanDitugaskan();

        $this->post(route('kurir.departure.mulai', $pengiriman), [
            'latitude' => -7.282,
            'longitude' => 112.795,
        ])->assertRedirect(route('kurir.live', $pengiriman));

        $this->assertSame(StatusPengiriman::Berangkat, $pengiriman->refresh()->status);
        $this->assertSame(StatusPesanan::Dikirim, $pengiriman->pesanan->status);
        $this->assertSame(1, $pengiriman->lokasiKurir()->count());
    }

    public function test_berangkat_tanpa_gps_tetap_jalan_tanpa_titik_lokasi(): void
    {
        $pengiriman = $this->pengirimanDitugaskan();

        $this->post(route('kurir.departure.mulai', $pengiriman), ['latitude' => '', 'longitude' => ''])
            ->assertRedirect(route('kurir.live', $pengiriman));

        $this->assertSame(0, $pengiriman->lokasiKurir()->count());
    }
}
