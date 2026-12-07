<?php

namespace Tests\Feature;

use App\Enums\StatusPesanan;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackagingChecklistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function pesanan(string $status): Pesanan
    {
        $pesanan = Pesanan::where('status', $status)->firstOrFail();
        $this->actingAs(User::findOrFail($pesanan->seller_id));

        return $pesanan;
    }

    public function test_packing_selesai_ditolak_kalau_box_belum_lengkap(): void
    {
        $pesanan = $this->pesanan('diproses');

        $this->post(route('seller.packaging.store', $pesanan), ['jumlah_box' => 0, 'selesai' => '1'])
            ->assertSessionHasErrors('jumlah_box');

        $this->assertSame(StatusPesanan::Diproses, $pesanan->refresh()->status);
        $this->assertFalse($pesanan->packagingChecklist->selesai);
    }

    public function test_menyimpan_progres_tanpa_menandai_selesai_tetap_di_halaman_packaging(): void
    {
        $pesanan = $this->pesanan('diproses');

        $this->post(route('seller.packaging.store', $pesanan), ['jumlah_box' => 120])
            ->assertRedirect(route('seller.packaging', $pesanan));

        $this->assertSame(120, $pesanan->packagingChecklist()->firstOrFail()->jumlah_box);
    }

    public function test_packing_lengkap_membuat_pesanan_siap_kirim(): void
    {
        $pesanan = $this->pesanan('diproses');

        $this->post(route('seller.packaging.store', $pesanan), [
            'jumlah_box' => $pesanan->jumlah_porsi,
            'selesai' => '1',
        ])->assertRedirect(route('seller.kurir', $pesanan));

        $this->assertSame(StatusPesanan::SiapKirim, $pesanan->refresh()->status);
    }

    public function test_pesanan_belum_bayar_tidak_bisa_ditandai_selesai_dikemas(): void
    {
        $pesanan = $this->pesanan('menunggu_pembayaran');

        $this->post(route('seller.packaging.store', $pesanan), [
            'jumlah_box' => $pesanan->jumlah_porsi,
            'selesai' => '1',
        ])->assertSessionHasErrors('selesai');

        $this->assertNull($pesanan->packagingChecklist()->first());
    }

    public function test_halaman_packaging_menampilkan_item_tanpa_menulis_data(): void
    {
        $pesanan = $this->pesanan('menunggu_pembayaran');

        $this->get(route('seller.packaging', $pesanan))
            ->assertOk()
            ->assertSee($pesanan->itemPesanan()->firstOrFail()->menu->nama);

        $this->assertNull($pesanan->packagingChecklist()->first());
    }
}
