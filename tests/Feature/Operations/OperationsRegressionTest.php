<?php

namespace Tests\Feature\Operations;

use App\Models\{Cassier, ContactMessage, Customer, Kategori, Pesanan, Produk, ProdukKadaluarsa, StoreSetting, User};
use App\Mail\PesananBaruKasirMail;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OperationsRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_report_and_exports_handle_string_expired_stock_shipping_discount_and_formula_injection(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $kategori = Kategori::create([
            'nama_kategori' => 'Cake',
            'gambar_kategori' => 'dummy.png',
        ]);

        $produk = Produk::create([
            'id_kategori' => $kategori->id_kategori,
            'nama_produk' => 'Tiramisu Box',
            'harga' => 100000,
            'status_produk' => '10',
            'jenis_produk' => 'showcase',
        ]);

        // Legacy non-numeric jumlah_stok ('Tersedia' & '5 Pcs') that previously caused PHP 8.3 TypeError
        ProdukKadaluarsa::create([
            'id_produk' => $produk->id_produk,
            'tanggal_expired' => now()->toDateString(),
            'jumlah_stok' => 'Tersedia',
            'status_tindakan' => 'Perlu Tindakan',
        ]);

        // Order with Rp 10,000 item discount (90,000) + Rp 20,000 shipping = Rp 110,000 total
        // plus formula-injection payload in customer_name
        Pesanan::create([
            'order_number' => '#RPT-FIX-01',
            'jenis_penjualan' => 'Online',
            'customer_name' => '=CMD|\' /C calc\'!A0',
            'email_pembeli' => 'buyer@example.com',
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'total' => 110000,
            'shipping_cost' => 20000,
            'items' => [
                [
                    'id' => $produk->id_produk,
                    'name' => 'Tiramisu Box',
                    'price' => 90000,
                    'original_price' => 100000,
                    'qty' => 1,
                ],
            ],
        ]);

        // 1. Sales report renders 200 and calculates exact Rp 10.000 discount (not 0!) & Bruto Rp 120.000
        $reportResp = $this->actingAs($admin)->get(route('all-sales.report'));
        $reportResp->assertStatus(200);
        $this->assertEquals(10000.0, (float) $reportResp->viewData('totalPotonganDiskon'));
        $this->assertEquals(120000.0, (float) $reportResp->viewData('totalPemasukkanAsli'));
        $this->assertEquals(110000.0, (float) $reportResp->viewData('totalPemasukkanSetelahDiskon'));
        $this->assertEquals(99, (int) $reportResp->viewData('jumlahProdukKadaluarsa'));

        // 2. Excel XML export succeeds without TypeError and neutralizes leading '='
        $xlsResp = $this->actingAs($admin)->get(route('export.all-sales'));
        $xlsResp->assertStatus(200);
        $this->assertStringContainsString('&apos;=CMD|', $xlsResp->getContent());

        // 3. CSV orders export neutralizes leading '=' with single quote
        $csvResp = $this->actingAs($admin)->get(route('export.orders'));
        $csvResp->assertStatus(200);
        $this->assertStringContainsString("'=CMD|", $csvResp->streamedContent());
    }
    public function test_database_cache_with_serializable_classes_false_handles_admin_layout_and_best_sellers(): void
    {
        config([
            'cache.default' => 'database',
            'cache.serializable_classes' => false,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);

        \App\Models\ContactMessage::create([
            'nama' => 'Rina Pelanggan',
            'email' => 'rina.pesan@zyhcorner.com',
            'subjek' => 'Tanya Stok',
            'pesan' => 'Apakah kue tart ready?',
            'status' => 'Belum Dibaca',
        ]);

        $produk = Produk::create([
            'nama_produk' => 'Cheesecake Lumer',
            'harga' => 65000,
            'status_produk' => '12',
            'jenis_produk' => 'showcase',
        ]);

        Pesanan::create([
            'order_number' => '#CACHE1',
            'jenis_penjualan' => 'Online',
            'payment_method' => 'COD',
            'customer_name' => 'Rina Pelanggan',
            'email_pembeli' => 'rina.pesan@zyhcorner.com',
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'total' => 130000,
            'items' => [
                ['id' => $produk->id_produk, 'name' => 'Cheesecake Lumer', 'price' => 65000, 'qty' => 2],
            ],
        ]);

        // 1st request populates database cache; 2nd request unserializes with serializable_classes = false
        $this->actingAs($admin)->get('/admin/dashboard')->assertStatus(200);
        $ordersResp = $this->actingAs($admin)->get(route('orders.index'));
        $ordersResp->assertStatus(200);
        $ordersResp->assertSee('Rina Pelanggan');
        $ordersResp->assertSee('rina.pesan@zyhcorner.com');

        // Storefront best-sellers cache miss -> cache hit with serializable_classes = false
        $this->get(route('home'))->assertStatus(200)->assertSee('Cheesecake Lumer');
        $this->get(route('home'))->assertStatus(200)->assertSee('Cheesecake Lumer');
    }
    public function test_kasir_cannot_overwrite_store_settings_or_delete_orders(): void
    {
        StoreSetting::set('store_phone', '081111111111', 'Telepon Toko', 'contact');

        $kasir = $this->createStaff([
            'nama' => 'Kasir Satu',
            'email' => 'kasir1@zyhcorner.com',
            'no_hp' => '082222222222',
            'role' => 'kasir',
        ]);

        // Updating kasir personal profile must NOT overwrite global store_phone
        $this->actingAs($kasir)->post(route('settings.profile.update'), [
            'nama' => 'Kasir Satu Updated',
            'email' => 'kasir1@zyhcorner.com',
            'no_hp' => '089999999999',
        ])->assertRedirect(route('settings.index'));

        $this->assertEquals('081111111111', StoreSetting::get('store_phone'));

        // Kasir cannot POST to store settings
        $this->actingAs($kasir)->postJson(route('settings.store.update'), [
            'store_name' => 'Hacked Store',
            'store_phone' => '080000000',
            'store_email' => 'hack@example.com',
            'store_address' => 'Nowhere',
        ])->assertStatus(403);

        // Kasir cannot DELETE orders
        $order = Pesanan::create([
            'order_number' => '#NODEL1',
            'jenis_penjualan' => 'Online',
            'customer_name' => 'Budi',
            'payment_status' => 'Pending',
            'order_status' => 'menunggu konfirmasi',
            'total' => 25000,
            'items' => [],
        ]);

        $this->actingAs($kasir)->delete(route('orders.destroy', $order->id))
            ->assertRedirect(route('orders.index'));

        $this->assertDatabaseHas('pesanans', ['id' => $order->id]);
    }
    public function test_only_users_with_active_linked_cashier_profiles_receive_notifications(): void
    {
        Mail::fake();
        $inactive = $this->createStaff(['role' => 'kasir', 'email' => 'deactive.kasir@zyhcorner.com']);
        $active = $this->createStaff(['role' => 'kasir', 'email' => 'active.kasir@zyhcorner.com']);
        $missing = User::factory()->create(['role' => 'kasir', 'email' => 'missing@example.test']);
        $admin = User::factory()->create(['role' => 'admin']);
        $activeProfile = Cassier::where('user_id', $active->user_id)->firstOrFail();
        $inactiveProfile = Cassier::where('user_id', $inactive->user_id)->firstOrFail();
        $activeProfile->update(['email' => $admin->email]);
        $inactiveProfile->update(['email' => $active->email, 'status' => 'Deactive']);
        $pesanan = Pesanan::create([
            'order_number' => '#TESTWV2',
            'jenis_penjualan' => 'Online',
            'payment_method' => 'COD',
            'customer_name' => 'Pelanggan Uji',
            'payment_status' => 'Pending',
            'order_status' => 'menunggu konfirmasi',
            'total' => 50000,
            'items' => [],
        ]);

        NotificationService::sendToKasir(new PesananBaruKasirMail($pesanan));

        Mail::assertSent(PesananBaruKasirMail::class, function ($mail) use ($active, $inactive, $missing, $admin) {
            return $mail->hasTo($active->email)
                && !$mail->hasTo($inactive->email)
                && !$mail->hasTo($missing->email)
                && !$mail->hasTo($admin->email);
        });
        Mail::assertSentCount(1);
    }
    public function test_customer_crud_preserves_separate_login_and_filters_actual_records(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $login = User::factory()->create(['role' => 'pelanggan', 'no_hp' => '081234567890']);
        $other = Customer::create(['name' => 'Excluded customer', 'status' => 'Active']);
        $this->actingAs($admin)->post(route('customers.store'), ['name' => 'Managed buyer', 'contact' => '+6281234567890', 'status' => 'Active', 'orders_count' => 0, 'spent' => 0])->assertRedirect(route('customers.index'));
        $buyer = Customer::where('name', 'Managed buyer')->firstOrFail();
        $this->assertEquals($login->user_id, $buyer->user_id);
        $this->put(route('customers.update', $buyer->id), ['name' => 'Managed buyer', 'contact' => '+6281234567890', 'status' => 'Blocked', 'orders_count' => 2, 'spent' => 50000])->assertRedirect(route('customers.index'));
        $this->get(route('customers.index', ['search' => 'Managed', 'filter' => 'Blocked']))->assertOk()->assertSee('Managed buyer')->assertDontSee($other->name);
        $this->delete(route('customers.destroy', $buyer->id))->assertRedirect(route('customers.index'));
        $this->assertDatabaseMissing('customers', ['id' => $buyer->id]);
        $this->assertDatabaseHas('users', ['user_id' => $login->user_id]);
    }

    public function test_customer_invalid_metrics_do_not_persist(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->postJson(route('customers.store'), ['name' => 'Invalid', 'status' => 'Unknown', 'orders_count' => -1, 'spent' => -1])->assertUnprocessable()->assertJsonValidationErrors(['status', 'orders_count', 'spent']);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_no_cashier_notification_is_sent_when_every_profile_is_missing_or_inactive(): void
    {
        Mail::fake();
        $inactive = $this->createStaff(['role' => 'kasir']);
        Cassier::where('user_id', $inactive->user_id)->update(['status' => 'Deactive']);
        User::factory()->create(['role' => 'kasir']);
        $order = Pesanan::create(['order_number' => '#NO-ACTIVE', 'customer_name' => 'Buyer', 'total' => 50000, 'items' => []]);

        NotificationService::sendToKasir(new PesananBaruKasirMail($order));

        Mail::assertNothingSent();
    }
}
