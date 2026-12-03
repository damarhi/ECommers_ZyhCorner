<?php

namespace Tests\Feature\Operations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Produk;
use App\Models\Kategori;
use App\Models\Customer;
use App\Models\Cassier;
use App\Models\Pesanan;
use App\Models\Retur;
use App\Models\Diskon;
use App\Models\Banner;

class AdminBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_bulk_delete_products(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kat = Kategori::create(['nama_kategori' => 'Pastry', 'gambar_kategori' => 'dummy.png']);

        $p1 = Produk::create([
            'id_kategori' => $kat->id_kategori,
            'nama_produk' => 'Croissant A',
            'harga' => 15000,
            'status_produk' => 'Tersedia',
        ]);
        $p2 = Produk::create([
            'id_kategori' => $kat->id_kategori,
            'nama_produk' => 'Croissant B',
            'harga' => 18000,
            'status_produk' => 'Tersedia',
        ]);

        $untouched = $p1->replicate();
        $untouched->save();

        $response = $this->actingAs($admin)->post(route('products.bulk-delete'), [
            'ids' => [$p1->id_produk, $p2->id_produk]
        ]);

        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('produks', ['id_produk' => $p1->id_produk]);
        $this->assertDatabaseMissing('produks', ['id_produk' => $p2->id_produk]);
        $this->assertDatabaseHas('produks', ['id_produk' => $untouched->id_produk]);
    }

    public function test_admin_can_bulk_delete_categories(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $c1 = Kategori::create(['nama_kategori' => 'Kategori 1', 'gambar_kategori' => 'k1.png']);
        $c2 = Kategori::create(['nama_kategori' => 'Kategori 2', 'gambar_kategori' => 'k2.png']);

        $untouched = $c1->replicate();
        $untouched->save();

        $response = $this->actingAs($admin)->post(route('categories.bulk-delete'), [
            'ids' => [$c1->id_kategori, $c2->id_kategori]
        ]);

        $response->assertRedirect(route('categories.index'));
        $this->assertDatabaseMissing('kategoris', ['id_kategori' => $c1->id_kategori]);
        $this->assertDatabaseMissing('kategoris', ['id_kategori' => $c2->id_kategori]);
        $this->assertDatabaseHas('kategoris', ['id_kategori' => $untouched->id_kategori]);
    }

    public function test_admin_can_bulk_delete_customers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $untouched = Customer::create(['name' => 'Unselected', 'status' => 'Active']);
        $cust1 = Customer::create(['name' => 'Budi', 'status' => 'Active']);
        $cust2 = Customer::create(['name' => 'Siti', 'status' => 'Active']);

        $response = $this->actingAs($admin)->post(route('customers.bulk-delete'), [
            'ids' => [$cust1->id, $cust2->id]
        ]);

        $response->assertRedirect(route('customers.index'));
        $this->assertDatabaseMissing('customers', ['id' => $cust1->id]);
        $this->assertDatabaseMissing('customers', ['id' => $cust2->id]);
        $this->assertDatabaseHas('customers', ['id' => $untouched->id]);
    }

    public function test_admin_can_bulk_delete_cassiers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $user1 = $this->createStaff(['role' => 'kasir', 'email' => 'kasir1@test.com']);
        $user2 = $this->createStaff(['role' => 'kasir', 'email' => 'kasir2@test.com']);
        $other = $this->createStaff(['role' => 'kasir', 'email' => 'unselected@example.test']);
        $cas1 = Cassier::where('user_id', $user1->user_id)->firstOrFail();
        $cas2 = Cassier::where('user_id', $user2->user_id)->firstOrFail();
        $untouched = Cassier::where('user_id', $other->user_id)->firstOrFail();
        $untouched->update(['email' => 'unselected-mirror@example.test']);
        $cas1->update(['email' => $other->email]);
        $protected = User::factory()->create(['role' => 'admin', 'email' => 'protected@example.test']);
        $cas2->update(['email' => $protected->email]);

        $response = $this->actingAs($admin)->post(route('cassiers.bulk-delete'), [
            'ids' => [$cas1->id, $cas2->id]
        ]);

        $response->assertRedirect(route('cassiers.index'));
        $this->assertDatabaseMissing('cassiers', ['id' => $cas1->id]);
        $this->assertDatabaseMissing('cassiers', ['id' => $cas2->id]);
        $this->assertDatabaseHas('cassiers', ['id' => $untouched->id]);
        $this->assertDatabaseMissing('users', ['user_id' => $user1->user_id]);
        $this->assertDatabaseMissing('users', ['user_id' => $user2->user_id]);
        $this->assertDatabaseHas('users', ['user_id' => $other->user_id]);
        $this->assertDatabaseHas('users', ['user_id' => $protected->user_id, 'role' => 'admin']);
    }

    public function test_admin_can_bulk_delete_orders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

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
        $this->assertDatabaseMissing('pesanans', ['id' => $ord1->id]);
        $this->assertDatabaseMissing('pesanans', ['id' => $ord2->id]);
        $this->assertDatabaseHas('pesanans', ['id' => $untouched->id]);
    }

    public function test_admin_can_bulk_delete_returs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $r1 = Retur::create([
            'customer_name' => 'User 1',
            'order_id' => '#ORD-1',
            'product_name' => 'Product A',
            'reason' => 'Rusak',
            'return_date' => now()->toDateString(),
            'status' => 'New',
        ]);
        $r2 = Retur::create([
            'customer_name' => 'User 2',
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

        $response->assertRedirect(route('returs.index'));
        $this->assertDatabaseMissing('returs', ['id' => $r1->id]);
        $this->assertDatabaseMissing('returs', ['id' => $r2->id]);
        $this->assertDatabaseHas('returs', ['id' => $untouched->id]);
    }

    public function test_invalid_bulk_requests_leave_existing_records_untouched(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $records = [
            ['products.bulk-delete', Produk::create(['nama_produk' => 'Keep product', 'harga' => 10000, 'status_produk' => '5']), 'produks', 'id_produk'],
            ['categories.bulk-delete', Kategori::create(['nama_kategori' => 'Keep category', 'gambar_kategori' => 'dummy.png']), 'kategoris', 'id_kategori'],
            ['customers.bulk-delete', Customer::create(['name' => 'Keep customer', 'status' => 'Active']), 'customers', 'id'],
            ['cassiers.bulk-delete', Cassier::where('user_id', $this->createStaff(['role' => 'kasir'])->user_id)->firstOrFail(), 'cassiers', 'id'],
            ['orders.bulk-delete', Pesanan::create(['order_number' => 'KEEP-ORDER', 'customer_name' => 'Buyer', 'total' => 10000]), 'pesanans', 'id'],
            ['returs.bulk-delete', Retur::create(['order_id' => 'KEEP-RETURN', 'customer_name' => 'Buyer', 'product_name' => 'Cake', 'reason' => 'Damaged', 'return_date' => '2026-11-25', 'status' => 'New']), 'returs', 'id'],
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
        $profiles = Cassier::whereIn('user_id', [$first->user_id, $second->user_id])->get();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $dispatcher = User::getEventDispatcher();
        User::setEventDispatcher(clone $dispatcher);
        User::deleted(static function (User $user) use ($second): void {
            if ($user->user_id === $second->user_id) {
                throw new \RuntimeException('Second user deletion failed');
            }
        });
        try {
            $this->post(route('cassiers.bulk-delete'), ['ids' => $profiles->modelKeys()])->assertServerError();
        } finally {
            User::setEventDispatcher($dispatcher);
        }
        foreach ($profiles as $profile) {
            $this->assertDatabaseHas('cassiers', ['id' => $profile->id, 'user_id' => $profile->user_id]);
            $this->assertDatabaseHas('users', ['user_id' => $profile->user_id]);
        }
    }
}
