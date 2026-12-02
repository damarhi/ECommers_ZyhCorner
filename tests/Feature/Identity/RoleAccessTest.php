<?php

namespace Tests\Feature\Identity;

use App\Models\ContactMessage;
use App\Models\Produk;
use PHPUnit\Framework\Attributes\DataProvider;

class RoleAccessTest extends IdentityTestCase
{
    public static function operationalPages(): array
    {
        return array_map(fn ($route) => [$route], ['admin.dashboard', 'orders.index', 'pos.index', 'returs.index', 'all-sales.index', 'settings.index', 'products.expired.index', 'messages.index', 'products.index', 'products.create']);
    }

    #[DataProvider('operationalPages')]
    public function test_cashier_can_open_operational_pages(string $route): void
    {
        $response = $this->actingAs($this->identity(['role' => 'kasir']))->get(route($route))->assertOk();
        match ($route) {
            'admin.dashboard' => $response->assertSee('Dashboard Shift Kasir'),
            'all-sales.index' => $response->assertSee('Riwayat Transaksi Toko')->assertDontSee('Total Omset Penjualan')->assertDontSee('Cetak Laporan Penjualan'),
            'settings.index' => $response->assertSee('Kasir Toko')->assertDontSee('Simpan Info Toko'),
            'products.expired.index' => $response->assertSee('Mode Cek Etalase (Lihat Saja)'),
            'products.index' => $response->assertSee('Produk Showcase'),
            'products.create' => $response->assertDontSee('value="kustom"', false),
            default => $response->assertOk(),
        };
    }

    public static function managementPages(): array
    {
        return array_map(fn ($route) => [$route], ['categories.index', 'discounts.index', 'banners.index', 'customers.index', 'cassiers.index', 'products.custom', 'all-sales.report', 'export.all-sales', 'export.customers', 'export.products']);
    }

    #[DataProvider('managementPages')]
    public function test_cashier_cannot_open_admin_only_pages_in_html_or_json(string $route): void
    {
        $this->actingAs($this->identity(['role' => 'kasir']))->get(route($route))->assertRedirect(route('orders.index'))->assertSessionHas('error', 'Anda tidak memiliki hak akses ke halaman ini.');
        $this->getJson(route($route))->assertForbidden()->assertJsonPath('success', false);
    }

    public static function adminPages(): array
    {
        return array_map(fn ($route) => [$route], ['admin.dashboard', 'categories.index', 'customers.index', 'cassiers.index', 'orders.index']);
    }

    #[DataProvider('adminPages')]
    public function test_admin_can_open_management_pages(string $route): void
    {
        $this->actingAs($this->identity(['role' => 'admin']))->get(route($route))->assertOk();
    }

    public function test_cashier_can_read_and_update_contact_message_but_cannot_delete_it(): void
    {
        $message = ContactMessage::create(['nama' => 'Tamu CS', 'email' => 'guest@example.com', 'subjek' => 'Jam buka', 'pesan' => 'Buka jam berapa?', 'status' => 'Belum Dibaca']);
        $this->actingAs($this->identity(['role' => 'kasir']))->get(route('messages.index'))->assertOk()->assertSee('Tamu CS');
        $this->patch(route('messages.update-status', $message->id), ['status' => 'Dibaca'])->assertRedirect();
        $this->assertSame('Dibaca', $message->fresh()->status);
        $this->delete(route('messages.destroy', $message->id))->assertRedirect(route('orders.index'));
        $this->postJson(route('messages.bulk-delete'), ['ids' => [$message->id]])->assertForbidden();
        $this->assertDatabaseHas('contact_messages', ['id' => $message->id, 'status' => 'Dibaca']);
    }

    public function test_cashier_can_create_and_update_showcase_but_forged_type_never_creates_custom_product(): void
    {
        $this->actingAs($this->identity(['role' => 'kasir']))->post(route('products.store'), ['nama_produk' => 'Donat Gula', 'harga' => 12000, 'status_produk' => '15', 'jenis_produk' => 'kustom', 'tanggal_expired' => now()->addDays(2)->toDateString()])->assertRedirect(route('products.index'));
        $product = Produk::where('nama_produk', 'Donat Gula')->sole();
        $this->assertSame('showcase', $product->jenis_produk);
        $this->get(route('products.edit', $product->id_produk))->assertOk();
        $this->put(route('products.update', $product->id_produk), ['nama_produk' => 'Donat Baru', 'harga' => 13000, 'status_produk' => '20', 'tanggal_expired' => now()->addDays(2)->toDateString()])->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('produks', ['id_produk' => $product->id_produk, 'nama_produk' => 'Donat Baru', 'harga' => 13000, 'status_produk' => '20', 'jenis_produk' => 'showcase']);
    }

    public function test_cashier_cannot_mutate_custom_product_by_direct_id_or_delete_showcase(): void
    {
        $showcase = Produk::create(['nama_produk' => 'Showcase', 'harga' => 10000, 'status_produk' => '8', 'jenis_produk' => 'showcase']);
        $custom = Produk::create(['nama_produk' => 'Wedding Cake', 'harga' => 500000, 'status_produk' => 'Berdasarkan Pesanan', 'jenis_produk' => 'kustom']);
        $this->actingAs($this->identity(['role' => 'kasir']))->get(route('products.edit', $custom->id_produk))->assertRedirect(route('orders.index'));
        $this->put(route('products.update', $custom->id_produk), ['nama_produk' => 'Hacked', 'harga' => 1, 'status_produk' => '1'])->assertRedirect(route('orders.index'));
        $this->delete(route('products.destroy', $showcase->id_produk))->assertRedirect(route('orders.index'));
        $this->postJson(route('products.bulk-delete'), ['ids' => [$showcase->id_produk]])->assertForbidden();
        $this->assertDatabaseHas('produks', ['id_produk' => $custom->id_produk, 'nama_produk' => 'Wedding Cake', 'harga' => 500000]);
        $this->assertDatabaseHas('produks', ['id_produk' => $showcase->id_produk, 'status_produk' => '8']);
    }

    public static function customerEndpoints(): array
    {
        $cases = [];
        foreach (['guest', 'admin', 'kasir'] as $role) {
            foreach (['GET settings', 'POST settings.account', 'POST settings.address', 'POST settings.password', 'POST settings.avatar', 'GET customer.addresses.index', 'POST customer.addresses.store', 'PUT customer.addresses.update', 'DELETE customer.addresses.destroy', 'POST customer.addresses.setDefault'] as $endpoint) {
                $cases[$role.' '.$endpoint] = [$role, $endpoint];
            }
        }
        return $cases;
    }

    #[DataProvider('customerEndpoints')]
    public function test_customer_account_endpoints_reject_guests_and_staff_without_mutation(string $role, string $endpoint): void
    {
        $owner = $this->identity();
        $address = $this->address($owner);
        if ($role !== 'guest') {
            $this->actingAs($this->identity(['role' => $role]));
        }
        [$method, $name] = explode(' ', $endpoint, 2);
        $url = route($name, str_starts_with($name, 'customer.addresses.') && in_array($method, ['PUT', 'DELETE']) || $name === 'customer.addresses.setDefault' ? ['id' => $address->id] : []);
        $this->json($method, $url, ['nama' => 'Hacked', 'street_address' => 'Hacked'])->assertStatus($role === 'guest' ? 401 : 403);
        $this->assertSame('Jl. Melati No. 1', $address->fresh()->street_address);
        $this->assertSame('Customer 1', $owner->fresh()->nama);
        $this->assertDatabaseCount('user_addresses', 1);
        if ($role === 'guest' && $name === 'settings') {
            $this->get(route('settings'))->assertRedirect(route('login'));
        }
    }

    public function test_customer_cannot_access_staff_http_or_json_pages(): void
    {
        $this->actingAs($this->identity())->get(route('admin.dashboard'))->assertForbidden();
        $this->getJson(route('orders.index'))->assertForbidden();
        $this->postJson(route('products.store'), ['nama_produk' => 'Forged'])->assertForbidden();
        $this->assertDatabaseCount('produks', 0);
    }
}
