<?php

namespace Tests\Feature\Security;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProtectedRouteBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_protected_route_rejects_guests_without_business_mutation(): void
    {
        $this->assertProtectedRoutesReject(null);
    }

    public function test_every_admin_route_rejects_customer_even_with_forged_payload(): void
    {
        $this->assertProtectedRoutesReject(Pengguna::factory()->create(), 'admin/');
    }

    private function assertProtectedRoutesReject(?Pengguna $user, ?string $prefix = null): void
    {
        $customerRoutes = [
            'checkout', 'checkout.post', 'order.success', 'dashboard', 'order.history', 'order.detail',
            'order.cancel', 'order.upload.proof', 'order.pay', 'order.checkPayment', 'order.return',
            'order.return.submit', 'return.detail', 'settings', 'settings.account', 'settings.password',
            'settings.address', 'settings.avatar', 'customer.addresses.index', 'customer.addresses.store',
            'customer.addresses.update', 'customer.addresses.destroy', 'customer.addresses.setDefault',
        ];
        // Bind existing resources so a missing model cannot mask role enforcement.
        \App\Models\Produk::create(['product_name' => 'Protected cake', 'price' => 10000, 'product_status' => '5']);
        \App\Models\Kategori::create(['category_name' => 'Protected category', 'category_image' => 'fixture.png']);
        \App\Models\Diskon::create(['product_id' => 1, 'discount_name' => 'Protected promo', 'discount_type' => 'persen', 'discount_value' => 10, 'status' => 'Aktif']);
        \App\Models\Spanduk::create(['banner_title' => 'Protected banner', 'banner_image' => 'fixture.png', 'banner_position' => 'home_hero', 'status' => 'Aktif']);
        \App\Models\Retur::create(['customer_name' => 'Buyer', 'order_id' => '#BOUNDARY', 'product_name' => 'Cake', 'reason' => 'Damaged', 'return_date' => now()->toDateString(), 'status' => 'New']);
        $tables = ['pengguna', 'pelanggan', 'kasir', 'produk', 'pesanan', 'retur', 'alamat_pengguna', 'pesan_kontak'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->get()->toJson();
        }

        foreach (Route::getRoutes() as $route) {
            $adminRoute = str_starts_with($route->uri(), 'admin/');
            if ((! $adminRoute && ! in_array($route->getName(), $customerRoutes, true))
                || ($prefix !== null && ! str_starts_with($route->uri(), $prefix))) {
                continue;
            }
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri().' must require authentication');
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                Auth::forgetGuards();
                if ($user !== null) {
                    $this->actingAs($user);
                }
                $response = $this->json($method, $uri, [
                    'role' => 'admin', 'user_id' => 999999, 'ids' => [999999],
                    'payment_status' => 'Paid', 'order_status' => 'selesai',
                ]);
                $this->assertSame($user === null ? 401 : 403, $response->status(), $method.' '.$uri);
            }
        }

        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->get()->toJson(), $table.' mutated after rejected requests');
        }
    }
}
