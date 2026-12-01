<?php

namespace Tests\Feature;

use App\Models\MenuKatering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KatalogSellerTest extends TestCase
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

    public function test_tombol_pratinjau_mengarah_ke_form_menu_seller(): void
    {
        $seller = $this->seller();
        $menu = MenuKatering::where('seller_id', $seller->id)->firstOrFail();

        $this->actingAs($seller)
            ->get(route('seller.katalog'))
            ->assertOk()
            ->assertSee(route('seller.menu', $menu->id), false)
            ->assertDontSee(route('buyer.menu', $menu->id), false);

        $this->get(route('seller.menu', $menu->id))->assertOk();
    }

    public function test_upload_supabase_gagal_menampilkan_pesan_ramah(): void
    {
        config([
            'filesystems.disks.supabase.url' => 'https://contoh.supabase.co',
            'filesystems.disks.supabase.key' => 'kunci-uji',
            'filesystems.disks.supabase.bucket' => 'pawonsync',
        ]);

        Http::fake([
            '*' => Http::response(['error' => 'Bucket not found'], 400),
        ]);

        $this->actingAs($this->seller());

        $this->post(route('seller.menu.store'), [
            'nama' => 'Menu Uji Upload',
            'harga' => 25000,
            'foto' => UploadedFile::fake()->image('menu.jpg'),
        ])->assertSessionHasErrors('foto');

        $this->assertDatabaseMissing('menu_katering', ['nama' => 'Menu Uji Upload']);
    }
}
