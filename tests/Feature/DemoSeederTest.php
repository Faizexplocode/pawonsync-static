<?php

namespace Tests\Feature;

use App\Enums\StatusPengiriman;
use App\Enums\StatusPesanan;
use App\Models\Pesanan;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_demo_bisa_langsung_dipakai_untuk_tiga_use_case(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);

        $demo = fn (string $nama) => Pesanan::where('alamat_venue', 'like', $nama.',%')->latest('id')->firstOrFail();
        $akun = fn (string $role) => User::where('email', $role.'@pawonsync.test')->firstOrFail();

        $packaging = $demo('Demo Packaging');
        $this->actingAs($akun('seller'))
            ->post(route('seller.packaging.store', $packaging), ['jumlah_box' => 50, 'selesai' => '1'])
            ->assertRedirect(route('seller.kurir', $packaging));

        $pengiriman = $demo('Demo Departure')->pengiriman;
        $this->actingAs($akun('kurir'))
            ->post(route('kurir.departure.mulai', $pengiriman))
            ->assertRedirect(route('kurir.live', $pengiriman));
        $this->assertSame(StatusPengiriman::Berangkat, $pengiriman->refresh()->status);

        $tiba = $demo('Demo Tiba');
        $this->actingAs($akun('buyer'))
            ->post(route('buyer.tiba.konfirmasi', $tiba))
            ->assertRedirect(route('buyer.pesanan.detail', $tiba));
        $this->assertSame(StatusPesanan::Selesai, $tiba->refresh()->status);
    }
}
