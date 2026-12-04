<?php

namespace Tests\Feature\Operations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Kategori;
use App\Models\Pelanggan;
use App\Models\Kasir;
use App\Models\Pesanan;
use App\Models\Retur;
use App\Models\Diskon;
use App\Models\Spanduk;

class AdminBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_bulk_delete_products(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);
        $kat = Kategori::create(['category_name' => 'Pastry', 'category_image' => 'dummy.png']);

        $p1 = Produk::create([
            'category_id' => $kat->category_id,
            'product_name' => 'Croissant A',
            'price' => 15000,
            'product_status' => 'Tersedia',
        ]);
        $p2 = Produk::create([
            'category_id' => $kat->category_id,
            'product_name' => 'Croissant B',
            'price' => 18000,
            'product_status' => 'Tersedia',
        ]);

        $untouched = $p1->replicate();
        $untouched->save();

        $response = $this->actingAs($admin)->post(route('products.bulk-delete'), [
            'ids' => [$p1->product_id, $p2->product_id]
        ]);

        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('produk', ['product_id' => $p1->product_id]);
        $this->assertDatabaseMissing('produk', ['product_id' => $p2->product_id]);
        $this->assertDatabaseHas('produk', ['product_id' => $untouched->product_id]);
    }

    public function test_admin_can_bulk_delete_categories(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $c1 = Kategori::create(['category_name' => 'Kategori 1', 'category_image' => 'k1.png']);
        $c2 = Kategori::create(['category_name' => 'Kategori 2', 'category_image' => 'k2.png']);

        $untouched = $c1->replicate();
        $untouched->save();

        $response = $this->actingAs($admin)->post(route('categories.bulk-delete'), [
            'ids' => [$c1->category_id, $c2->category_id]
        ]);

        $response->assertRedirect(route('categories.index'));
        $this->assertDatabaseMissing('kategori', ['category_id' => $c1->category_id]);
        $this->assertDatabaseMissing('kategori', ['category_id' => $c2->category_id]);
        $this->assertDatabaseHas('kategori', ['category_id' => $untouched->category_id]);
    }

    public function test_admin_can_bulk_delete_customers(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $untouched = Pelanggan::create(['name' => 'Unselected', 'status' => 'Active']);
        $cust1 = Pelanggan::create(['name' => 'Budi', 'status' => 'Active']);
        $cust2 = Pelanggan::create(['name' => 'Siti', 'status' => 'Active']);

        $response = $this->actingAs($admin)->post(route('customers.bulk-delete'), [
            'ids' => [$cust1->id, $cust2->id]
        ]);

        $response->assertRedirect(route('pelanggan.index'));
        $this->assertDatabaseMissing('pelanggan', ['id' => $cust1->id]);
        $this->assertDatabaseMissing('pelanggan', ['id' => $cust2->id]);
        $this->assertDatabaseHas('pelanggan', ['id' => $untouched->id]);
    }

    public function test_admin_can_bulk_delete_cassiers(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $user1 = $this->createStaff(['role' => 'kasir', 'email' => 'kasir1@test.com']);
        $user2 = $this->createStaff(['role' => 'kasir', 'email' => 'kasir2@test.com']);
        $other = $this->createStaff(['role' => 'kasir', 'email' => 'unselected@example.test']);
        $cas1 = Kasir::where('user_id', $user1->user_id)->firstOrFail();
        $cas2 = Kasir::where('user_id', $user2->user_id)->firstOrFail();
        $untouched = Kasir::where('user_id', $other->user_id)->firstOrFail();
        $untouched->update(['email' => 'unselected-mirror@example.test']);
        $cas1->update(['email' => $other->email]);
        $protected = Pengguna::factory()->create(['role' => 'admin', 'email' => 'protected@example.test']);
        $cas2->update(['email' => $protected->email]);

        $response = $this->actingAs($admin)->post(route('cassiers.bulk-delete'), [
            'ids' => [$cas1->id, $cas2->id]
        ]);

        $response->assertRedirect(route('kasir.index'));
        $this->assertDatabaseMissing('kasir', ['id' => $cas1->id]);
        $this->assertDatabaseMissing('kasir', ['id' => $cas2->id]);
        $this->assertDatabaseHas('kasir', ['id' => $untouched->id]);
        $this->assertDatabaseMissing('pengguna', ['user_id' => $user1->user_id]);
        $this->assertDatabaseMissing('pengguna', ['user_id' => $user2->user_id]);
        $this->assertDatabaseHas('pengguna', ['user_id' => $other->user_id]);
        $this->assertDatabaseHas('pengguna', ['user_id' => $protected->user_id, 'role' => 'admin']);
    }

    public function test_admin_can_bulk_delete_orders(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $ord1 = Pesanan::create([
            'order_number' => '#ORD-BULK-1',
            'customer_name' => 'Pelanggan 1',
            'total' => 50000,
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
        ]);
        $ord2 = Pesanan::create([
            'order_number' => '#ORD-BULK-2',
            'customer_name' => 'Pelanggan 2',
            'total' => 75000,
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
        ]);

        $untouched = $ord1->replicate();
        $untouched->order_number = '#ORD-UNSELECTED';
        $untouched->save();

        $response = $this->actingAs($admin)->post(route('orders.bulk-delete'), [
            'ids' => [$ord1->id, $ord2->id]
        ]);

        $response->assertRedirect(route('orders.index'));
        $this->assertDatabaseMissing('pesanan', ['id' => $ord1->id]);
        $this->assertDatabaseMissing('pesanan', ['id' => $ord2->id]);
        $this->assertDatabaseHas('pesanan', ['id' => $untouched->id]);
    }

    public function test_admin_can_bulk_delete_returs(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $r1 = Retur::create([
            'customer_name' => 'Pengguna 1',
            'order_id' => '#ORD-1',
            'product_name' => 'Product A',
            'reason' => 'Rusak',
            'return_date' => now()->toDateString(),
            'status' => 'New',
        ]);
        $r2 = Retur::create([
            'customer_name' => 'Pengguna 2',
            'order_id' => '#ORD-2',
            'product_name' => 'Product B',
            'reason' => 'Cacat',
            'return_date' => now()->toDateString(),
            'status' => 'New',
        ]);

        $untouched = $r1->replicate();
        $untouched->save();

        $response = $this->actingAs($admin)->post(route('returs.bulk-delete'), [
            'ids' => [$r1->id, $r2->id]
        ]);

        $response->assertRedirect(route('retur.index'));
        $this->assertDatabaseMissing('retur', ['id' => $r1->id]);
        $this->assertDatabaseMissing('retur', ['id' => $r2->id]);
        $this->assertDatabaseHas('retur', ['id' => $untouched->id]);
    }

    public function test_invalid_bulk_requests_leave_existing_records_untouched(): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']));
        $records = [
            ['products.bulk-delete', Produk::create(['product_name' => 'Keep product', 'price' => 10000, 'product_status' => '5']), 'produk', 'product_id'],
            ['categories.bulk-delete', Kategori::create(['category_name' => 'Keep category', 'category_image' => 'dummy.png']), 'kategori', 'category_id'],
            ['pelanggan.bulk-delete', Pelanggan::create(['name' => 'Keep customer', 'status' => 'Active']), 'pelanggan', 'id'],
            ['kasir.bulk-delete', Kasir::where('user_id', $this->createStaff(['role' => 'kasir'])->user_id)->firstOrFail(), 'kasir', 'id'],
            ['orders.bulk-delete', Pesanan::create(['order_number' => 'KEEP-ORDER', 'customer_name' => 'Buyer', 'total' => 10000]), 'pesanan', 'id'],
            ['retur.bulk-delete', Retur::create(['order_id' => 'KEEP-RETURN', 'customer_name' => 'Buyer', 'product_name' => 'Cake', 'reason' => 'Damaged', 'return_date' => '2026-11-25', 'status' => 'New']), 'retur', 'id'],
        ];
        foreach ($records as [$route, $record, $table, $key]) {
            $id = $record->getKey();
            foreach ([[], ['ids' => []], ['ids' => 'malformed']] as $payload) {
                $this->postJson(route($route), $payload)->assertUnprocessable()->assertJsonValidationErrors('ids');
                $this->assertDatabaseHas($table, [$key => $id]);
            }
            $this->postJson(route($route), ['ids' => [$id, 999999]])->assertUnprocessable()->assertJsonValidationErrors('ids.1');
            $this->assertDatabaseHas($table, [$key => $id]);
        }
    }

    public function test_cashier_bulk_deletion_failure_rolls_back_all_selected_identities(): void
    {
        $first = $this->createStaff(['role' => 'kasir']);
        $second = $this->createStaff(['role' => 'kasir']);
        $profiles = Kasir::whereIn('user_id', [$first->user_id, $second->user_id])->get();
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']));
        $dispatcher = Pengguna::getEventDispatcher();
        Pengguna::setEventDispatcher(clone $dispatcher);
        Pengguna::deleted(static function (Pengguna $user) use ($second): void {
            if ($user->user_id === $second->user_id) {
                throw new \RuntimeException('Second user deletion failed');
            }
        });
        try {
            $this->post(route('cassiers.bulk-delete'), ['ids' => $profiles->modelKeys()])->assertServerError();
        } finally {
            Pengguna::setEventDispatcher($dispatcher);
        }
        foreach ($profiles as $profile) {
            $this->assertDatabaseHas('kasir', ['id' => $profile->id, 'user_id' => $profile->user_id]);
            $this->assertDatabaseHas('pengguna', ['user_id' => $profile->user_id]);
        }
    }
}
