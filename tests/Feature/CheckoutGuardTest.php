<?php

namespace Tests\Feature;

use App\Models\KalenderKapasitas;
use App\Models\MenuKatering;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function buyer(): User
    {
        return User::where('email', 'buyer@pawonsync.test')->firstOrFail();
    }

    private function menu(): MenuKatering
    {
        return MenuKatering::whereHas(
            'seller',
            fn ($query) => $query->where('email', 'seller@pawonsync.test')
        )->firstOrFail();
    }

    private function tambahKeKeranjang(int $qty = 50): void
    {
        $this->actingAs($this->buyer());

        $this->post(route('buyer.keranjang.tambah'), [
            'menu_id' => $this->menu()->id,
            'qty' => $qty,
        ])->assertRedirect(route('buyer.keranjang'));
    }

    public function test_qty_di_bawah_minimal_ditolak_saat_update_keranjang(): void
    {
        $this->tambahKeKeranjang(50);

        $cart = session('keranjang');
        $key = array_key_first($cart['items']);

        $this->patch(route('buyer.keranjang.update'), [
            'key' => $key,
            'qty' => 1,
        ])->assertSessionHasErrors('qty');

        $this->assertSame(50, session('keranjang')['items'][$key]['qty']);
    }

    public function test_checkout_menolak_item_di_bawah_minimal_walau_keranjang_dimanipulasi(): void
    {
        $buyer = $this->buyer();
        $menu = $this->menu();

        $this->actingAs($buyer)
            ->withSession([
                'keranjang' => [
                    'seller_id' => $menu->seller_id,
                    'items' => [
                        'uji' => [
                            'menu_id' => $menu->id,
                            'paket_id' => null,
                            'opsi_ids' => [],
                            'qty' => 5,
                        ],
                    ],
                ],
            ]);

        $sebelum = Pesanan::count();

        $this->post(route('buyer.checkout.store'), [
            'tanggal_acara' => now()->addDays(20)->toDateString(),
            'waktu_acara' => '11:00',
            'alamat_venue' => 'Graha ITS Sukolilo, Surabaya',
        ])->assertSessionHasErrors('keranjang');

        $this->assertSame($sebelum, Pesanan::count());
    }

    public function test_checkout_membuat_pesanan_dan_menambah_kapasitas_terpakai(): void
    {
        $this->tambahKeKeranjang(30);

        $tanggal = now()->addDays(21)->toDateString();
        $sebelum = Pesanan::count();

        $this->post(route('buyer.checkout.store'), [
            'tanggal_acara' => $tanggal,
            'waktu_acara' => '11:00',
            'alamat_venue' => 'Graha ITS Sukolilo, Surabaya',
        ])->assertRedirect();

        $this->assertSame($sebelum + 1, Pesanan::count());

        $kapasitas = KalenderKapasitas::query()
            ->where('seller_id', $this->menu()->seller_id)
            ->whereDate('tanggal', $tanggal)
            ->firstOrFail();

        $this->assertSame(30, $kapasitas->terpakai);
    }

    public function test_checkout_ditolak_kalau_kapasitas_tidak_cukup(): void
    {
        $menu = $this->menu();
        $tanggal = now()->addDays(22)->toDateString();

        $kapasitas = KalenderKapasitas::query()
            ->where('seller_id', $menu->seller_id)
            ->whereDate('tanggal', $tanggal)
            ->firstOrFail();

        $kapasitas->update([
            'kapasitas_maks' => 10,
            'terpakai' => 0,
        ]);

        $this->tambahKeKeranjang(30);
        $sebelum = Pesanan::count();

        $this->post(route('buyer.checkout.store'), [
            'tanggal_acara' => $tanggal,
            'waktu_acara' => '11:00',
            'alamat_venue' => 'Graha ITS Sukolilo, Surabaya',
        ])->assertSessionHasErrors('tanggal_acara');

        $this->assertSame($sebelum, Pesanan::count());
        $this->assertSame(0, (int) KalenderKapasitas::query()
            ->where('seller_id', $menu->seller_id)
            ->whereDate('tanggal', $tanggal)
            ->value('terpakai'));
    }
}
