<?php

namespace Tests\Feature\Commerce;

use App\Models\Pelanggan;
use App\Models\AlamatPengguna;
use App\Models\PengaturanToko;
use PHPUnit\Framework\Attributes\DataProvider;

class CustomerOrdersTest extends CommerceTestCase
{
    public function test_guest_cannot_access_dashboard_history_or_detail(): void
    {
        foreach ([route('dashboard'), route('order.history'), route('order.detail', 99999)] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_empty_dashboard_and_history_show_customer_empty_states(): void
    {
        $owner = $this->customer(['address' => null]);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Belum Ada Alamat Pengiriman');
        $this->get(route('order.history'))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
    }

    public function test_dashboard_exact_normalized_phone_fallback_links_customer_and_seeds_default_address_once(): void
    {
        $owner = $this->customer(['name' => 'Phone Owner', 'phone_number' => '82345678901', 'address' => null]);
        $customer = Pelanggan::create(['name' => 'Legacy Owner', 'contact' => '082345678901', 'location' => 'Bandung Commerce', 'status' => 'Active']);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Bandung Commerce');
        $this->get(route('dashboard'))->assertOk();
        $this->assertEquals('Bandung Commerce', $owner->fresh()->address);
        $this->assertEquals($owner->user_id, $customer->fresh()->user_id);
        $this->assertDatabaseHas('alamat_pengguna', ['user_id' => $owner->user_id, 'street_address' => 'Bandung Commerce', 'is_default' => true]);
        $this->assertEquals(1, AlamatPengguna::where('user_id', $owner->user_id)->count());
    }

    public function test_same_name_and_null_phone_do_not_leak_another_customers_address(): void
    {
        $victim = $this->customer(['name' => 'Same Name']);
        Pelanggan::create(['user_id' => $victim->user_id, 'name' => 'Same Name', 'contact' => null, 'location' => 'PRIVATE ADDRESS 99', 'status' => 'Active']);
        $owner = $this->customer(['name' => 'Same Name', 'phone_number' => null, 'address' => null]);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee('PRIVATE ADDRESS 99');
        $this->assertNull($owner->fresh()->address);
        $this->assertEquals(0, AlamatPengguna::where('user_id', $owner->user_id)->count());
    }

    public function test_dashboard_shows_only_owned_saved_addresses_and_recent_orders(): void
    {
        $owner = $this->customer(['address' => 'Jl. Utama']);
        foreach ([['Rumah Utama', 'Jl. Merdeka No. 45', true], ['Kantor Cabang', 'Jl. Tuanku Tambusai No. 88', false]] as [$label, $street, $default]) {
            AlamatPengguna::create(['user_id' => $owner->user_id, 'label' => $label, 'recipient_name' => 'Budi Merdeka', 'recipient_phone' => '081233445566', 'street_address' => $street, 'destination_area_name' => 'Tampan, Pekanbaru', 'postal_code' => '28292', 'is_default' => $default]);
        }
        $other = $this->customer();
        AlamatPengguna::create(['user_id' => $other->user_id, 'label' => 'Private warehouse', 'recipient_name' => 'Other', 'recipient_phone' => '08129999999', 'street_address' => 'PRIVATE STREET 88', 'is_default' => true]);
        $owned = $this->order($owner, ['order_number' => '#OWNEDRECENT']);
        $foreign = $this->order($other, ['order_number' => '#PRIVATERECENT']);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Rumah Utama')->assertSee('Kantor Cabang')->assertSee('Budi Merdeka')->assertSee('Jl. Merdeka No. 45')->assertSee('Jl. Tuanku Tambusai No. 88')->assertSee('Tampan, Pekanbaru')->assertSee('28292')->assertDontSee('PRIVATE STREET 88')->assertSee($owned->order_number)->assertDontSee($foreign->order_number);
    }

    public static function historyFilters(): array
    {
        return ['processing' => ['processing', 'dikemas'], 'on the way' => ['on_the_way', 'sedang dikirim'], 'completed' => ['completed', 'selesai'], 'canceled' => ['canceled', 'batal']];
    }

    #[DataProvider('historyFilters')]
    public function test_history_filters_owned_orders_without_exposing_other_customers(string $filter, string $state): void
    {
        $owner = $this->customer();
        $matching = $this->order($owner, ['order_number' => '#MATCHFILTER', 'order_status' => $state, 'payment_status' => 'Paid']);
        $other = $this->order($owner, ['order_number' => '#EXCLUDEDSTATE', 'order_status' => $state === 'selesai' ? 'dikemas' : 'selesai', 'payment_status' => 'Paid']);
        $foreign = $this->order($this->customer(['name' => $owner->name]), ['order_number' => '#FOREIGNFILTER', 'order_status' => $state, 'payment_status' => 'Paid']);
        $this->actingAs($owner)->get(route('order.history', ['status' => $filter]))->assertOk()->assertSee($matching->order_number)->assertDontSee($other->order_number)->assertDontSee($foreign->order_number);
    }

    public function test_history_paginates_five_orders_and_preserves_legacy_email_ownership(): void
    {
        $owner = $this->customer();
        for ($i = 1; $i <= 6; $i++) {
            $this->order($owner, ['order_number' => '#PAGE' . $i, 'user_id' => null, 'created_at' => now()->subMinutes($i)]);
        }
        $this->actingAs($owner)->get(route('order.history'))->assertOk()->assertSee('#PAGE1')->assertSee('#PAGE5')->assertDontSee('#PAGE6')->assertViewHas('orders', fn ($orders) => $orders->total() === 6 && $orders->perPage() === 5);
        $this->get(route('order.history', ['page' => 2]))->assertOk()->assertSee('#PAGE6')->assertDontSee('#PAGE1');
    }

    public function test_changing_email_preserves_linked_and_legacy_order_access(): void
    {
        $owner = $this->customer();
        $linked = $this->order($owner);
        $legacy = $this->order($owner, ['user_id' => null]);
        $this->actingAs($owner)->postJson(route('settings.account'), ['nama' => $owner->name, 'email' => 'commerce.updated@example.com', 'no_hp' => $owner->phone_number])->assertOk();
        $this->actingAs($owner->fresh())->get(route('order.detail', $linked->id))->assertOk();
        $this->get(route('order.detail', $legacy->id))->assertOk();
    }

    public function test_order_history_and_detail_keep_purchase_values_after_catalog_rename_and_reprice(): void
    {
        PengaturanToko::set('store_phone', '081298765432');
        $owner = $this->customer();
        $product = $this->product(['product_name' => 'Original Cherry Tart', 'price' => 50000, 'allows_custom_text' => true]);
        $order = $this->order($owner, [
            'order_number' => '#DETAILSNAP', 'payment_method' => 'Midtrans (BCA)', 'payment_status' => 'Paid', 'order_status' => 'sedang dikirim',
            'shipping_method' => 'JNE Express', 'shipping_address' => 'Jl. Historical Address No. 12', 'order_notes' => 'Kirim sore hari', 'total' => 115000,
            'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2, 'custom_text' => 'Selamat Ulang Tahun!']],
        ]);
        $product->update(['product_name' => 'Renamed Cherry Dessert', 'price' => 999000]);

        $response = $this->actingAs($owner)->get(route('order.detail', $order->id));
        $response->assertOk()->assertSee('#DETAILSNAP')->assertSee('Original Cherry Tart')->assertDontSee('Renamed Cherry Dessert')
            ->assertSee('Rp. 50.000')->assertSee('Rp. 100.000')->assertDontSee('Rp. 999.000')
            ->assertSee('Selamat Ulang Tahun!')->assertSee('Jl. Historical Address No. 12')->assertSee('Kirim sore hari')
            ->assertSee('JNE Express')->assertSee('Rp. 15.000')->assertSee('Rp. 115.000')->assertSee('6281298765432')->assertSee($order->resi_code);
        $this->get(route('order.history'))->assertOk()->assertSee('#DETAILSNAP')->assertSee('Dalam Perjalanan')
            ->assertSee('Rp. 115.000')->assertSee('(2 Products)')->assertSee('JNE Express')->assertSee($order->resi_code);
    }

    public function test_legacy_local_snapshot_images_resolve_on_all_customer_order_surfaces(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('historical.png', 'historical-image');
        $owner = $this->customer();
        $order = $this->order($owner, [
            'items' => [['name' => 'Historical Cake', 'price' => 25000, 'qty' => 1,
                'image' => 'http://localhost:8080/storage/historical.png']],
        ]);
        $this->actingAs($owner);
        foreach ([route('dashboard'), route('order.history'), route('order.detail', $order->id)] as $url) {
            $this->get($url)->assertOk()->assertSee(asset('storage/historical.png'), false)
                ->assertDontSee('http://localhost:8080/storage/historical.png', false);
        }
    }

    public function test_external_snapshot_is_preserved_and_missing_local_snapshot_uses_logo(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $owner = $this->customer();
        $order = $this->order($owner, ['items' => [
            ['name' => 'External Cake', 'price' => 25000, 'qty' => 1, 'image' => 'https://cdn.example.test/cake.png'],
            ['name' => 'Missing Cake', 'price' => 25000, 'qty' => 1, 'image' => 'missing.png'],
        ]]);
        $this->actingAs($owner)->get(route('order.detail', $order->id))->assertOk()
            ->assertSee('https://cdn.example.test/cake.png', false)
            ->assertSee(asset('image/logo_circle.png'), false);
    }

    public function test_deleted_product_snapshot_and_canceled_status_still_render_without_foreign_access(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['order_status' => 'batal', 'payment_status' => 'Cancelled']);
        $this->actingAs($owner)->get(route('order.detail', $order->id))->assertOk()->assertSee('Historical Brownies')->assertSee('Pesanan Dibatalkan');
        $this->actingAs($this->customer())->get(route('order.detail', $order->id))->assertNotFound();
        $this->get(route('order.detail', 99999))->assertNotFound();
    }
}
