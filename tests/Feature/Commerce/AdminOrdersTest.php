<?php

namespace Tests\Feature\Commerce;

use App\Models\Diskon;
use App\Models\ProdukKadaluarsa;
use App\Models\Retur;
use App\Models\UserAddress;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class AdminOrdersTest extends CommerceTestCase
{
    public function test_online_order_list_combines_search_payment_and_state_filters(): void
    {
        $owner = $this->customer();
        $match = $this->order($owner, ['order_number' => '#MATCHONLINE', 'payment_status' => 'Paid']);
        $offline = $this->order($owner, ['order_number' => '#MATCHOFFLINE', 'jenis_penjualan' => 'Offline', 'payment_status' => 'Paid']);
        $pending = $this->order($owner, ['order_number' => '#MATCHPENDING']);
        $this->actingAs($this->staff())->get(route('orders.index', ['search' => 'MATCH', 'payment_status' => ['Paid'], 'order_status' => ['menunggu konfirmasi']]))->assertOk()->assertSee($match->order_number)->assertDontSee($offline->order_number)->assertDontSee($pending->order_number);
    }

    public function test_order_filters_normalize_scalar_array_empty_unknown_and_nested_values(): void
    {
        $owner = $this->customer();
        for ($i = 0; $i < 11; $i++) $this->order($owner, ['order_number' => '#FILTER' . $i, 'payment_status' => 'Paid', 'order_status' => 'dikemas']);
        $this->order($owner, ['order_number' => '#EXCLUDED', 'order_status' => 'selesai']);
        $this->actingAs($this->staff());
        foreach ([['payment_status' => 'Paid', 'order_status' => 'dikemas'], ['payment_status' => ['Paid'], 'order_status' => ['dikemas', 'dikirim']]] as $filters) {
            $this->get(route('orders.index', $filters + ['search' => 'FILTER', 'page' => 2]))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === 11 && $orders->count() === 1)->assertDontSee('#EXCLUDED');
        }
        foreach ([[], ['payment_status' => '', 'order_status' => []], ['payment_status' => 'All', 'order_status' => [['invalid']]]] as $filters) {
            $this->get(route('orders.index', $filters))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === 12);
        }
        $this->get(route('orders.index', ['payment_status' => 'unknown', 'order_status' => 'unknown']))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->total() === 0);
    }

    public function test_manual_order_creation_redirects_to_pos_without_creating_untracked_order(): void
    {
        $this->actingAs($this->staff())->post(route('orders.store'), ['total' => 1, 'items' => []])->assertRedirect(route('pos.index'));
        $this->assertDatabaseCount('pesanans', 0);
    }

    public function test_staff_update_cancels_and_restores_once_and_rejects_invalid_state_or_total(): void
    {
        $product = $this->product(['status_produk' => '3']);
        $order = $this->order($this->customer(), ['items' => [['id' => $product->id_produk, 'name' => $product->nama_produk, 'price' => 50000, 'qty' => 2]]]);
        $this->actingAs($this->staff())->put(route('orders.update', $order->id), ['payment_status' => 'Pending', 'order_status' => 'batal'])->assertRedirect(route('orders.index'));
        $this->put(route('orders.update', $order->id), ['payment_status' => 'Pending', 'order_status' => 'batal'])->assertRedirect(route('orders.index'));
        $this->assertEquals(5, $product->fresh()->stok);
        $this->assertNotNull($order->fresh()->stock_restored_at);
        $this->putJson(route('orders.update', $order->id), ['payment_status' => 'invalid', 'order_status' => 'unknown', 'total' => -1])->assertUnprocessable()->assertJsonValidationErrors(['payment_status', 'order_status', 'total']);
        $this->assertEquals('batal', $order->fresh()->order_status);
        $this->assertEquals(100000, $order->fresh()->total);
    }

    public function test_staff_cannot_bypass_manual_transfer_verification_or_reopen_or_downgrade(): void
    {
        foreach (['admin', 'kasir'] as $role) {
            $this->actingAs($this->staff($role));
            foreach ([null, 'bukti_pembayaran/new.jpg', 'bukti_pembayaran/rejected.jpg'] as $proof) {
                $owner = $this->customer();
                $product = $this->product(['status_produk' => '3']);
                $metric = \App\Models\Customer::create(['user_id' => $owner->user_id, 'name' => $owner->nama, 'orders_count' => 7, 'spent' => 123]);
                $metricBefore = $metric->fresh()->getAttributes();
                $order = $this->order($owner, ['payment_method' => 'Transfer Bank', 'bukti_pembayaran' => $proof, 'catatan_verifikasi_pembayaran' => $proof === 'bukti_pembayaran/rejected.jpg' ? 'Bukti ditolak' : null, 'items' => [['id' => $product->id_produk, 'name' => $product->nama_produk, 'price' => 50000, 'qty' => 2]]]);
                if ($proof) Storage::disk('public')->put($proof, 'proof');
                $before = $order->fresh()->getAttributes();
                $itemsBefore = $order->itemSnapshots();
                foreach ([['Paid', 'menunggu konfirmasi'], ['Pending', 'dikemas'], ['Paid', 'dikirim'], ['Pending', 'selesai']] as [$payment, $state]) {
                    $this->putJson(route('orders.update', $order->id), ['payment_status' => $payment, 'order_status' => $state, 'total' => 1, 'customer_name' => 'Forged'])->assertUnprocessable();
                    $this->assertSame($before, $order->fresh()->getAttributes());
                    $this->assertSame($itemsBefore, $order->fresh()->itemSnapshots());
                    $this->assertSame($metricBefore, $metric->fresh()->getAttributes());
                    $this->assertEquals(3, $product->fresh()->stok);
                    if ($proof) Storage::disk('public')->assertExists($proof);
                }
                $this->from(route('orders.index'))->put(route('orders.update', $order->id), ['payment_status' => 'Paid', 'order_status' => 'dikemas'])->assertSessionHasErrors('payment_status');
                $this->assertSame($before, $order->fresh()->getAttributes());
                $this->assertSame($itemsBefore, $order->fresh()->itemSnapshots());
                $this->assertSame($metricBefore, $metric->fresh()->getAttributes());
            }
            $paid = $this->order($this->customer(), ['payment_method' => 'Transfer Bank', 'payment_status' => 'Paid']);
            $this->put(route('orders.update', $paid->id), ['payment_status' => 'Paid', 'order_status' => 'dikirim'])->assertRedirect(route('orders.index'));
            $this->putJson(route('orders.update', $paid->id), ['payment_status' => 'Pending', 'order_status' => 'dikirim'])->assertUnprocessable();
            $this->assertSame('Paid', $paid->fresh()->payment_status);
            $canceled = $this->order($this->customer(), ['order_status' => 'batal']);
            $this->putJson(route('orders.update', $canceled->id), ['payment_status' => 'Pending', 'order_status' => 'dikemas'])->assertUnprocessable();
            $this->assertSame('batal', $canceled->fresh()->order_status);
        }
    }

    public function test_invoice_never_resolves_a_namesake_or_conflicting_email_and_preserves_snapshots(): void
    {
        $other = $this->customer(['nama' => 'Shared Name', 'no_hp' => 'PRIVATE-PHONE']);
        UserAddress::create(['user_id' => $other->user_id, 'label' => 'PRIVATE-LABEL', 'recipient_name' => 'Shared Name', 'recipient_phone' => 'PRIVATE-PHONE', 'destination_area_name' => 'PRIVATE-AREA', 'postal_code' => '99999', 'street_address' => 'PRIVATE-STREET', 'notes' => 'PRIVATE-NOTES', 'latitude' => 1, 'longitude' => 2, 'is_default' => true]);
        $owner = $this->customer(['no_hp' => 'OWNER-PHONE']);
        $this->actingAs($this->staff());
        foreach ([['user_id' => null, 'email_pembeli' => null], ['user_id' => $owner->user_id, 'email_pembeli' => $other->email], ['user_id' => null, 'email_pembeli' => $other->email]] as $identity) {
            $order = $this->order($owner, array_merge(['customer_name' => 'Shared Name', 'alamat_pengiriman' => null], $identity));
            $response = $this->get(route('orders.invoice', $order->id))->assertOk();
            foreach (['PRIVATE-PHONE', 'PRIVATE-LABEL', 'PRIVATE-AREA', '99999', 'PRIVATE-STREET', 'PRIVATE-NOTES'] as $private) $response->assertDontSee($private);
            $response->assertViewHas('customerAddress', fn ($address) => $address['street'] === null && $address['gps'] === null);
        }
        $snapshot = $this->order($other, ['alamat_pengiriman' => 'Historical Street', 'catatan_pesanan' => '[Penerima: Recipient (SNAPSHOT-PHONE)]']);
        $this->get(route('orders.invoice', $snapshot->id))->assertOk()->assertSee('Historical Street')->assertSee('SNAPSHOT-PHONE')->assertDontSee('PRIVATE-STREET')->assertDontSee('PRIVATE-NOTES')->assertDontSee('PRIVATE-PHONE');
        $other->update(['email' => 'changed-invoice@example.test']);
        $this->get(route('orders.invoice', $snapshot->id))->assertOk()->assertSee('Historical Street')->assertSee('SNAPSHOT-PHONE');
        $other->delete();
        $this->get(route('orders.invoice', $snapshot->id))->assertOk()->assertSee('Historical Street')->assertSee('SNAPSHOT-PHONE');
    }

    public function test_invoice_gps_snapshot_excludes_current_profile_destination_details(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['name' => 'Historical Destination', 'address' => ['road' => 'Historical Road', 'city' => 'Historical Area', 'postcode' => '12345']])]);
        $owner = $this->customer(['alamat' => 'Current Profile Street']);
        $address = UserAddress::create(['user_id' => $owner->user_id, 'label' => 'Current Label', 'recipient_name' => 'Current Recipient', 'recipient_phone' => '081211223344', 'destination_area_name' => 'Current Area', 'postal_code' => '98765', 'street_address' => 'Current Address Street', 'notes' => 'Current Notes', 'latitude' => 2, 'longitude' => 103, 'is_default' => true]);
        $order = $this->order($owner, ['alamat_pengiriman' => null, 'catatan_pesanan' => '[Titik GPS: 0.498718, 101.454788]']);
        $this->actingAs($this->staff());
        foreach ([true, false] as $hasDefaultAddress) {
            if (!$hasDefaultAddress) $address->delete();
            $response = $this->get(route('orders.invoice', $order->id))->assertOk()
                ->assertSee('Historical Destination')->assertSee('Historical Road')->assertSee('0.498718, 101.454788')
                ->assertViewHas('customerAddress', fn ($destination) => $destination['gps'] === '0.498718, 101.454788' && $destination['label'] === null && $destination['notes'] === null);
            foreach (['Current Profile Street', 'Current Label', 'Current Area', '98765', 'Current Address Street', 'Current Notes', '2, 103'] as $current) $response->assertDontSee($current);
        }
    }

    public function test_invoice_uses_snapshot_prices_custom_text_shipping_and_missing_product_fallback(): void
    {
        $owner = $this->customer(['no_hp' => '081399887766']);
        $product = $this->product(['nama_produk' => 'Current renamed cake', 'harga' => 999999]);
        $order = $this->order($owner, [
            'customer_name' => 'Sarah Amalia', 'payment_method' => 'Transfer BCA', 'payment_status' => 'Paid', 'shipping_method' => 'JNE Reguler',
            'alamat_pengiriman' => 'Jl. Mawar No. 45, Pelalawan', 'catatan_pesanan' => 'Tolong kirimkan sore hari', 'total' => 115000, 'shipping_cost' => 15000,
            'items' => [['id' => $product->id_produk, 'name' => 'Historical Tart', 'price' => 50000, 'qty' => 1, 'custom_text' => 'Happy Seventeen'], ['name' => 'Deleted Choux', 'price' => 50000, 'qty' => 1]],
        ]);
        $this->actingAs($this->staff())->get(route('orders.invoice', $order->id))->assertOk()->assertSee($order->order_number)->assertSee('Sarah Amalia')->assertSee('081399887766')->assertSee('JNE Reguler')->assertSee('Jl. Mawar No. 45, Pelalawan')->assertSee('Tolong kirimkan sore hari')->assertSee('Historical Tart')->assertSee('Deleted Choux')->assertSee('Happy Seventeen')->assertSee('Rp. 100.000')->assertSee('Rp. 15.000')->assertSee('Rp. 115.000')->assertSee('[LUNAS]');
    }

    public function test_invoice_resolves_linked_address_details_and_offline_takeaway(): void
    {
        $owner = $this->customer();
        UserAddress::create(['user_id' => $owner->user_id, 'label' => 'Rumah Pribadi', 'recipient_name' => 'Dian Permata', 'recipient_phone' => '081211223344', 'destination_area_name' => 'Pangkalan Kerinci, Pelalawan', 'postal_code' => '28654', 'street_address' => 'Jl. Melati Blok B No. 10', 'notes' => 'Pagar hitam samping warung', 'is_default' => true]);
        $order = $this->order($owner, ['alamat_pengiriman' => null]);
        $this->actingAs($this->staff())->get(route('orders.invoice', $order->id))->assertOk()->assertSee('Rumah Pribadi')->assertSee('Jl. Melati Blok B No. 10')->assertSee('Pangkalan Kerinci, Pelalawan')->assertSee('28654')->assertSee('Pagar hitam samping warung');
        $offline = $this->order($owner, ['jenis_penjualan' => 'Offline', 'alamat_pengiriman' => null, 'email_pembeli' => null, 'customer_name' => 'Walk-in Commerce']);
        $this->get(route('orders.invoice', $offline->id))->assertOk()->assertSee('Ambil di Toko / Kasir Langsung');
    }

    public function test_invoice_and_order_list_resolve_gps_and_hide_internal_note_annotations(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['name' => 'Simpang Harapan Raya 2', 'display_name' => 'Simpang Harapan Raya 2, Jalan Jenderal Sudirman, Pekanbaru', 'address' => ['road' => 'Jalan Jenderal Sudirman', 'city' => 'Pekanbaru', 'postcode' => '28288']])]);
        $order = $this->order($this->customer(), ['alamat_pengiriman' => 'sdasda (Kode Pos: 1231)', 'catatan_pesanan' => '[Penerima: Budi (081298765432)] [Titik GPS: 0.498718, 101.454788 | https://maps.google.com/?q=0.498718,101.454788] Tolong jangan dibanting']);
        $this->actingAs($this->staff())->get(route('orders.invoice', $order->id))->assertOk()->assertSee('Jalan Jenderal Sudirman')->assertSee('28288')->assertSee('Tolong jangan dibanting')->assertDontSee('[Penerima:')->assertDontSee('[Titik GPS:');
        $this->get(route('orders.index'))->assertOk()->assertSee('Jalan Jenderal Sudirman')->assertSee('Simpang Harapan Raya 2')->assertSee('081298765432')->assertSee('Tolong jangan dibanting')->assertDontSee('[Penerima:')->assertDontSee('[Titik GPS:');
    }

    public function test_invoice_is_staff_only_and_missing_invoice_is_not_found(): void
    {
        $order = $this->order($this->customer());
        $this->get(route('orders.invoice', $order->id))->assertRedirect(route('login'));
        $this->actingAs($this->customer())->get(route('orders.invoice', $order->id))->assertForbidden();
        $this->actingAs($this->staff('kasir'))->get(route('orders.invoice', $order->id))->assertOk()->assertSee($order->order_number);
        $this->get(route('orders.invoice', 99999))->assertNotFound();
    }

    public function test_admin_delete_cleans_local_proof_and_preserves_unselected_orders(): void
    {
        $owner = $this->customer();
        Storage::disk('public')->put('bukti_pembayaran/deleted.jpg', 'proof');
        $deleted = $this->order($owner, ['bukti_pembayaran' => 'bukti_pembayaran/deleted.jpg']);
        $kept = $this->order($owner);
        $this->actingAs($this->staff())->delete(route('orders.destroy', $deleted->id))->assertRedirect(route('orders.index'));
        $this->assertDatabaseMissing('pesanans', ['id' => $deleted->id]);
        $this->assertDatabaseHas('pesanans', ['id' => $kept->id]);
        Storage::disk('public')->assertMissing('bukti_pembayaran/deleted.jpg');
    }

    public function test_all_sales_search_uses_the_historical_product_name_and_preserves_json_totals(): void
    {
        $owner = $this->customer();
        $term = 'Black Forest';
        $product = $this->product(['nama_produk' => 'Current Chocolate Cake']);
        $match = $this->order($owner, ['order_number' => '#SALESMATCH', 'payment_status' => 'Paid', 'order_status' => 'selesai', 'total' => 200000, 'items' => [['id' => $product->id_produk, 'name' => 'Black Forest Cake', 'price' => 100000, 'qty' => 2]]]);
        $foreign = $this->order($owner, ['order_number' => '#SALESEXCLUDED', 'jenis_penjualan' => 'Offline', 'items' => [['name' => 'Tiramisu', 'price' => 50000, 'qty' => 2]]]);
        $this->actingAs($this->staff())->get(route('all-sales.index', ['search' => $term]))->assertOk()->assertSee($match->order_number)->assertDontSee($foreign->order_number);
        $this->get(route('all-sales.index', ['search' => $term]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee($match->order_number)->assertDontSee($foreign->order_number)->assertSee('Menampilkan 1 - 1 dari 1 hasil');
        $this->getJson(route('all-sales.index', ['search' => $term, 'ajax' => 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('totalPendapatan', 'Rp. 200.000')->assertJsonPath('totalOnlineCount', 1)->assertJsonPath('totalOfflineCount', 0);
        $this->get(route('all-sales.index', ['search' => $product->nama_produk]))->assertOk()->assertDontSee($match->order_number);
    }

    public function test_all_sales_ajax_search_has_honest_empty_result(): void
    {
        $this->actingAs($this->staff())->get(route('all-sales.index', ['search' => 'Nonexistent Commerce Cake']), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Tidak ada data yang cocok')->assertSee('Nonexistent Commerce Cake');
    }

    public function test_sales_report_combines_online_date_and_discount_filters(): void
    {
        $owner = $this->customer();
        $product = $this->product();
        Diskon::create(['id_produk' => $product->id_produk, 'nama_diskon' => 'Ten percent', 'tipe_diskon' => 'persen', 'nilai_diskon' => 10, 'status' => 'aktif']);
        $match = $this->order($owner, ['order_number' => '#REPORTMATCH', 'payment_status' => 'Paid', 'order_status' => 'selesai', 'total' => 45000, 'items' => [['id' => $product->id_produk, 'name' => $product->nama_produk, 'price' => 45000, 'qty' => 1]]]);
        $excluded = $this->order($owner, ['order_number' => '#REPORTEXCLUDED', 'jenis_penjualan' => 'Offline', 'created_at' => now()->subDays(10)]);
        ProdukKadaluarsa::create(['id_produk' => $product->id_produk, 'tanggal_expired' => now()->toDateString(), 'jumlah_stok' => 5, 'status_tindakan' => 'Dimusnahkan']);
        Retur::create(['customer_name' => $owner->nama, 'order_id' => $match->order_number, 'product_name' => $product->nama_produk, 'reason' => 'Kemasan rusak', 'return_date' => now()->toDateString(), 'status' => 'Done']);
        $this->actingAs($this->staff())->get(route('all-sales.report', ['jenis_penjualan' => 'Online', 'preset' => 'today', 'has_discount' => 'Yes']))->assertOk()->assertSee($match->order_number)->assertDontSee($excluded->order_number)->assertSee('45.000');
    }
}
