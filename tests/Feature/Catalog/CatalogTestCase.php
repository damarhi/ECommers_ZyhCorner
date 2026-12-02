<?php

namespace Tests\Feature\Catalog;

use App\Models\Kategori;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class CatalogTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-08-15 12:00:00', config('app.timezone')));
        Mail::fake();
        Storage::fake('public');
    }

    protected function category(array $attributes = []): Kategori
    {
        return Kategori::create(array_replace([
            'nama_kategori' => 'Artisan Bakery',
            'gambar_kategori' => 'kategori_images/fixture.jpg',
        ], $attributes));
    }

    protected function product(array $attributes = []): Produk
    {
        return Produk::create(array_replace($this->productInput(), $attributes));
    }

    protected function productInput(array $attributes = []): array
    {
        return array_replace([
            'nama_produk' => 'Butter Croissant',
            'jenis_produk' => 'showcase',
            'harga' => 50000,
            'status_produk' => '8',
            'deskripsi' => 'Fresh handmade pastry',
            'tanggal_expired' => '2026-08-20',
        ], $attributes);
    }

    protected function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        return $admin;
    }
}
