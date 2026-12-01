<?php

namespace Tests\Feature;

use App\Enums\StatusPesanan;
use App\Models\MilestoneDapur;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestoneDapurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function seller(): User
    {
        return User::where('email', 'seller@pawonsync.test')->firstOrFail();
    }

    private function pesananDikonfirmasi(): Pesanan
    {
        $buyer = User::where('email', 'buyer@pawonsync.test')->firstOrFail();

        $pesanan = Pesanan::create([
            'buyer_id' => $buyer->id,
            'seller_id' => $this->seller()->id,
            'tanggal_acara' => now()->addDays(31)->toDateString(),
            'waktu_acara' => '11:00:00',
            'alamat_venue' => 'Venue Uji Milestone',
            'jumlah_porsi' => 40,
            'total_harga' => 1_000_000,
            'status' => StatusPesanan::Dikonfirmasi,
        ]);

        $pesanan->milestoneDapur()->create([
            'status' => 'dikonfirmasi',
            'waktu' => now(),
        ]);

        return $pesanan;
    }

    public function test_milestone_tidak_boleh_dilompati(): void
    {
        $pesanan = $this->pesananDikonfirmasi();

        $this->actingAs($this->seller())
            ->post(route('seller.milestone.store', $pesanan), ['status' => 'siap_kirim'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('milestone_dapur', [
            'pesanan_id' => $pesanan->id,
            'status' => 'siap_kirim',
        ]);

        $this->assertSame(StatusPesanan::Dikonfirmasi, $pesanan->refresh()->status);
    }

    public function test_milestone_berurutan_tersimpan_sampai_siap_kirim(): void
    {
        $pesanan = $this->pesananDikonfirmasi();

        $this->actingAs($this->seller());

        $this->post(route('seller.milestone.store', $pesanan), ['status' => 'belanja'])
            ->assertRedirect(route('seller.milestone', $pesanan));
        $this->assertSame(StatusPesanan::Diproses, $pesanan->refresh()->status);

        $this->post(route('seller.milestone.store', $pesanan), ['status' => 'memasak'])
            ->assertRedirect(route('seller.milestone', $pesanan));

        $this->post(route('seller.milestone.store', $pesanan), ['status' => 'siap_kirim'])
            ->assertSessionHasErrors('status');

        $this->post(route('seller.milestone.store', $pesanan), ['status' => 'packing'])
            ->assertRedirect(route('seller.milestone', $pesanan));

        $this->post(route('seller.milestone.store', $pesanan), ['status' => 'siap_kirim'])
            ->assertRedirect(route('seller.milestone', $pesanan));

        $this->assertSame(StatusPesanan::SiapKirim, $pesanan->refresh()->status);
        $this->assertSame(5, MilestoneDapur::where('pesanan_id', $pesanan->id)->count());
    }
}
