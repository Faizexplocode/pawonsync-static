<?php

namespace Tests\Feature;

use App\Enums\StatusPengiriman;
use App\Models\BahanBaku;
use App\Models\KalkulasiBahan;
use App\Models\KomponenResep;
use App\Models\Pengiriman;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Alur baru yang mengikuti robustness, sequence diagram, dan domain model v3.2.
 */
class KonsistensiDiagramTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_suc2_menyimpan_menu_lengkap_dengan_komponen_resep_dan_bahan_baku(): void
    {
        $seller = User::where('email', 'seller@pawonsync.test')->firstOrFail();

        $this->actingAs($seller)->post(route('seller.menu.store'), [
            'nama' => 'Nasi Liwet Test',
            'harga' => 30000,
            'gramasi' => 450,
            'resep_bahan' => ['Beras', 'Ayam', ''],
            'resep_jumlah' => [150, 120, ''],
            'resep_satuan' => ['gram', 'gram', 'gram'],
        ])->assertRedirect(route('seller.katalog'));

        $menu = $seller->menuKatering()->where('nama', 'Nasi Liwet Test')->firstOrFail();

        $this->assertSame(2, $menu->komponenResep()->count());
        $this->assertTrue(BahanBaku::where('seller_id', $seller->id)->where('nama', 'Beras')->exists());
        $this->assertSame('450.00', (string) $menu->dummyPlate->gramasi);
    }

    public function test_suc3_kalkulasi_bahan_per_tanggal_dan_simpan_hasil(): void
    {
        $pesanan = Pesanan::whereNotIn('status', ['dibatalkan'])->whereHas('itemPesanan')->firstOrFail();
        $seller = User::findOrFail($pesanan->seller_id);
        $menuId = $pesanan->itemPesanan()->value('menu_id');

        $bahanUji = BahanBaku::create(['seller_id' => $seller->id, 'nama' => 'Bahan Uji', 'satuan' => 'gram', 'stok' => 1000]);
        $bahanUji->komponenResep()->create(['menu_id' => $menuId, 'jumlah_per_porsi' => 100]);
        $jumlahBahan = KomponenResep::where('menu_id', $menuId)->distinct()->count('bahan_baku_id');

        $tanggal = $pesanan->tanggal_acara->toDateString();

        $this->actingAs($seller)
            ->post(route('seller.kalkulasi.hitung'), ['tanggal' => $tanggal])
            ->assertOk()
            ->assertSee('Bahan Uji');

        $this->post(route('seller.kalkulasi.simpan'), ['tanggal' => $tanggal])
            ->assertRedirect(route('seller.kalkulasi'));

        $kalkulasi = KalkulasiBahan::where('seller_id', $seller->id)->firstOrFail();
        $this->assertGreaterThanOrEqual($jumlahBahan, $kalkulasi->detailKalkulasi()->count());
        $this->assertTrue($kalkulasi->detailKalkulasi()->where('bahan_baku_id', $bahanUji->id)->exists());
    }

    public function test_suc3_tanggal_tanpa_pesanan_menampilkan_error(): void
    {
        $seller = User::where('email', 'seller@pawonsync.test')->firstOrFail();

        $this->actingAs($seller)
            ->post(route('seller.kalkulasi.hitung'), ['tanggal' => '1990-01-01'])
            ->assertSessionHasErrors('tanggal');
    }

    public function test_suc5_checklist_item_tersimpan(): void
    {
        $pesanan = Pesanan::where('status', 'diproses')->firstOrFail();
        $itemIds = $pesanan->itemPesanan()->pluck('id')->all();

        $this->actingAs(User::findOrFail($pesanan->seller_id))
            ->post(route('seller.packaging.store', $pesanan), ['jumlah_box' => 1, 'checklist' => $itemIds])
            ->assertRedirect(route('seller.packaging', $pesanan));

        $this->assertSame(
            count($itemIds),
            $pesanan->packagingChecklist->itemChecklist()->where('dicentang', true)->count(),
        );
    }

    public function test_suc7_kalender_menampilkan_jadwal_harian(): void
    {
        $pesanan = Pesanan::firstOrFail();

        $this->actingAs(User::findOrFail($pesanan->seller_id))
            ->get(route('seller.kalender', ['tanggal' => $pesanan->tanggal_acara->toDateString()]))
            ->assertOk()
            ->assertViewHas('harian');
    }

    public function test_buc3_foto_progres_dan_buc4_lokasi_eta(): void
    {
        $pengiriman = Pengiriman::where('status', StatusPengiriman::Berangkat->value)->firstOrFail();
        $pesanan = $pengiriman->pesanan;

        $this->actingAs(User::findOrFail($pesanan->buyer_id));

        $this->get(route('buyer.pesanan.foto', $pesanan))->assertOk()->assertSee('Foto Progres');

        $this->getJson(route('buyer.tracking.lokasi', $pesanan))
            ->assertOk()
            ->assertJsonStructure(['status', 'latitude', 'longitude', 'eta_menit']);
    }
}
