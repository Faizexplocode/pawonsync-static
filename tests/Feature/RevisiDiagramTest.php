<?php

namespace Tests\Feature;

use App\Enums\StatusPengiriman;
use App\Enums\StatusPesanan;
use App\Models\KomponenResep;
use App\Models\Pengiriman;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Revisi lanjutan: BUC-6 foto + pengaturan nama, KUC-1 item pesanan, SUC-6 kurir sibuk, data resep demo.
 */
class RevisiDiagramTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_buc6_ulasan_menyimpan_pilihan_foto_dan_menyembunyikan_nama(): void
    {
        Storage::fake('public');
        config(['filesystems.disks.supabase.url' => '', 'filesystems.disks.supabase.key' => '']);

        $pesanan = Pesanan::where('status', StatusPesanan::Selesai->value)->doesntHave('ulasan')->first()
            ?? tap(Pesanan::where('status', StatusPesanan::Selesai->value)->firstOrFail(), fn (Pesanan $p) => $p->ulasan()->delete());

        $this->actingAs(User::findOrFail($pesanan->buyer_id))
            ->post(route('buyer.ulasan.store', $pesanan), [
                'rating' => 5,
                'komentar' => 'Mantap',
                'pilihan' => ['Tepat waktu', 'Rasa enak'],
                'foto' => UploadedFile::fake()->image('ulasan.jpg'),
                'sembunyikan_nama' => '1',
            ])->assertRedirect();

        $ulasan = $pesanan->ulasan()->firstOrFail();

        $this->assertSame(['Tepat waktu', 'Rasa enak'], $ulasan->daftarPilihan());
        $this->assertNotNull($ulasan->foto_url);
        $this->assertFalse($ulasan->tampilkan_nama);
        $this->assertSame('Pelanggan PawonSync', $ulasan->namaPengulas());
    }

    public function test_buc6_pilihan_di_luar_daftar_ditolak(): void
    {
        $pesanan = Pesanan::where('status', StatusPesanan::Selesai->value)->firstOrFail();
        $pesanan->ulasan()->delete();

        $this->actingAs(User::findOrFail($pesanan->buyer_id))
            ->post(route('buyer.ulasan.store', $pesanan), ['rating' => 4, 'pilihan' => ['<script>']])
            ->assertSessionHasErrors('pilihan.0');
    }

    public function test_kuc1_detail_tugas_menampilkan_item_pesanan_dan_packaging(): void
    {
        $pengiriman = Pengiriman::where('status', StatusPengiriman::Ditugaskan->value)->firstOrFail();
        $menu = $pengiriman->pesanan->itemPesanan()->firstOrFail()->menu;

        $this->actingAs(User::findOrFail($pengiriman->kurir_id))
            ->get(route('kurir.tugas.detail', $pengiriman))
            ->assertOk()
            ->assertSee('Item pesanan')
            ->assertSee($menu->nama);
    }

    public function test_suc6_kurir_yang_bertugas_di_tanggal_sama_ditolak(): void
    {
        $aktif = Pengiriman::where('status', StatusPengiriman::Ditugaskan->value)->firstOrFail();
        $kurirSibuk = User::findOrFail($aktif->kurir_id);

        $pesanan = Pesanan::where('status', StatusPesanan::SiapKirim->value)->doesntHave('pengiriman')->first()
            ?? $this->pesananSiapKirimBaru($aktif->pesanan);
        $pesanan->update(['tanggal_acara' => $aktif->pesanan->tanggal_acara]);

        $this->actingAs(User::findOrFail($pesanan->seller_id))
            ->post(route('seller.kurir.tugaskan', $pesanan), ['kurir_id' => $kurirSibuk->id, 'eta_menit' => 30])
            ->assertSessionHasErrors(['kurir_id' => 'Kurir '.$kurirSibuk->nama.' sedang bertugas di tanggal yang sama. Pilih kurir lain.']);

        $this->assertFalse($pesanan->pengiriman()->exists());
    }

    public function test_resep_seeder_mengisi_komponen_resep_untuk_menu_demo(): void
    {
        $this->assertGreaterThan(0, KomponenResep::count());
    }

    private function pesananSiapKirimBaru(Pesanan $contoh): Pesanan
    {
        $pesanan = $contoh->replicate(['id']);
        $pesanan->status = StatusPesanan::SiapKirim;
        $pesanan->save();
        $pesanan->itemPesanan()->create(['menu_id' => $contoh->itemPesanan()->value('menu_id'), 'qty' => 10]);
        $pesanan->packagingChecklist()->create(['selesai' => true, 'jumlah_box' => 10]);

        return $pesanan;
    }
}
