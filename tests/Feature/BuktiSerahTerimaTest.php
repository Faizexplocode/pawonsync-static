<?php

namespace Tests\Feature;

use App\Enums\StatusPengiriman;
use App\Models\BuktiSerahTerima;
use App\Models\Pengiriman;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BuktiSerahTerimaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Storage::fake('public');
    }

    public function test_bukti_ditolak_sebelum_kurir_berangkat(): void
    {
        $pengiriman = Pengiriman::where('status', StatusPengiriman::Ditugaskan->value)->firstOrFail();

        $this->actingAs($pengiriman->kurir)
            ->post(route('kurir.bukti.store', $pengiriman), [
                'foto' => UploadedFile::fake()->image('bukti.jpg'),
                'penerima' => 'Staf Venue',
                'jumlah_box' => 10,
            ])
            ->assertSessionHasErrors('foto');

        $this->assertDatabaseMissing('bukti_serah_terima', ['pengiriman_id' => $pengiriman->id]);
        $this->assertSame(StatusPengiriman::Ditugaskan, $pengiriman->refresh()->status);
    }

    public function test_bukti_tersimpan_dan_status_jadi_tiba_setelah_berangkat(): void
    {
        $pengiriman = Pengiriman::where('status', StatusPengiriman::Berangkat->value)->firstOrFail();

        $this->actingAs($pengiriman->kurir)
            ->post(route('kurir.bukti.store', $pengiriman), [
                'foto' => UploadedFile::fake()->image('bukti.jpg'),
                'penerima' => 'Staf Venue',
                'jumlah_box' => $pengiriman->pesanan->jumlah_porsi,
            ])
            ->assertRedirect(route('kurir.tugas'));

        $pengiriman->refresh();

        $this->assertSame(StatusPengiriman::Tiba, $pengiriman->status);
        $this->assertSame(1, BuktiSerahTerima::where('pengiriman_id', $pengiriman->id)->count());
    }
}
