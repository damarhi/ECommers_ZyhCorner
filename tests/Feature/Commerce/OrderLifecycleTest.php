<?php

namespace Tests\Feature\Commerce;

use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;

class OrderLifecycleTest extends CommerceTestCase
{
    public static function cancellableStates(): array
    {
        return ['pending' => ['menunggu pembayaran', 'Pending', 'Cancelled'], 'awaiting COD' => ['menunggu konfirmasi', 'Pending', 'Cancelled'], 'paid awaiting' => ['menunggu konfirmasi', 'Paid', 'Paid']];
    }

    #[DataProvider('cancellableStates')]
    public function test_owner_cancel_restores_stock_once_and_preserves_paid_audit(string $state, string $payment, string $expected): void
    {
        $owner = $this->customer();
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($owner, ['order_status' => $state, 'payment_status' => $payment, 'items' => [['id' => $product->product_id, 'qty' => 2, 'price' => 50000, 'name' => $product->product_name]]]);
        $this->actingAs($owner)->postJson(route('order.cancel', $order->id), ['cancel_reason' => '<b>Salah varian</b>'])->assertOk()->assertJsonPath('success', true);
        $order->refresh();
        $this->assertEquals('batal', $order->order_status);
        $this->assertEquals($expected, $order->payment_status);
        $this->assertEquals('Salah varian', $order->cancel_reason);
        $this->assertNotNull($order->stock_restored_at);
        $this->assertEquals(5, $product->fresh()->stock);
        $this->postJson(route('order.cancel', $order->id))->assertStatus(400)->assertJsonPath('success', false);
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public static function lockedStates(): array
    {
        return ['packed' => ['dikemas'], 'shipped' => ['dikirim'], 'finished' => ['selesai'], 'canceled' => ['batal']];
    }

    #[DataProvider('lockedStates')]
    public function test_owner_cannot_cancel_after_confirmation(string $state): void
    {
        $owner = $this->customer();
        $product = $this->product();
        $order = $this->order($owner, ['order_status' => $state, 'payment_status' => 'Paid', 'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        $this->actingAs($owner)->postJson(route('order.cancel', $order->id), ['cancel_reason' => 'Change address'])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertEquals($state, $order->fresh()->order_status);
        $this->assertNull($order->fresh()->stock_restored_at);
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public function test_cancellation_is_owned_and_reason_has_a_255_character_boundary(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner);
        $this->actingAs($this->customer(['name' => $owner->name]))->postJson(route('order.cancel', $order->id))->assertNotFound();
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
        $this->actingAs($owner)->postJson(route('order.cancel', $order->id), ['cancel_reason' => str_repeat('A', 256)])->assertOk();
        $this->assertEquals(str_repeat('A', 255), $order->fresh()->cancel_reason);
    }

    public static function expiryBoundary(): array
    {
        return ['before' => [86399, false], 'exactly 24 hours' => [86400, false], 'after' => [86401, true]];
    }

    #[DataProvider('expiryBoundary')]
    public function test_unpaid_order_auto_cancel_boundary_and_repeated_reads(int $age, bool $expired): void
    {
        $owner = $this->customer();
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank', 'order_status' => 'menunggu pembayaran', 'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'qty' => 2, 'price' => 50000]], 'created_at' => now()->subSeconds($age)]);
        $this->actingAs($owner)->get(route('order.history'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
        $this->assertEquals($expired ? 'batal' : 'menunggu pembayaran', $order->fresh()->order_status);
        $this->assertEquals($expired ? 'Cancelled' : 'Pending', $order->fresh()->payment_status);
        $this->assertEquals($expired ? 5 : 3, $product->fresh()->stock);
    }

    public function test_expiry_ignores_paid_other_owner_and_recently_rejected_proof(): void
    {
        $owner = $this->customer();
        $old = now()->subHours(26);
        $paid = $this->order($owner, ['payment_status' => 'Paid', 'order_status' => 'menunggu pembayaran', 'created_at' => $old]);
        $foreign = $this->order($this->customer(), ['order_status' => 'menunggu pembayaran', 'created_at' => $old]);
        $rejected = $this->order($owner, ['payment_method' => 'Transfer Bank', 'order_status' => 'menunggu pembayaran', 'payment_verification_notes' => 'Bukti ditolak: Nominal kurang (15 Juni 2026, 11:00 WIB)', 'created_at' => $old]);
        $this->actingAs($owner)->get(route('order.history'))->assertOk();
        foreach ([$paid, $foreign, $rejected] as $order) {
            $this->assertEquals('menunggu pembayaran', $order->fresh()->order_status);
            $this->assertNull($order->fresh()->stock_restored_at);
        }
    }

    public static function staffRoles(): array
    {
        return ['admin' => ['admin'], 'cashier' => ['kasir']];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_quick_confirm_preserves_payment_and_does_not_reduce_stock_twice(string $role): void
    {
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($this->customer(), ['items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        $this->actingAs($this->staff($role))->postJson(route('orders.quickConfirm', $order->id))->assertOk()->assertJsonPath('order_status', 'dikemas')->assertJsonPath('status_label', 'Sedang Dikemas');
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        $this->postJson(route('orders.quickConfirm', $order->id))->assertUnprocessable();
        $this->assertEquals('dikemas', $order->fresh()->order_status);
        $this->assertEquals(3, $product->fresh()->stock);
    }

    public function test_quick_confirmation_rejects_manual_transfer_and_ineligible_states(): void
    {
        $owner = $this->customer();
        $this->actingAs($this->staff());
        foreach (['menunggu pembayaran', 'dikemas', 'dikirim', 'selesai', 'batal'] as $state) {
            $order = $this->order($owner, ['order_status' => $state]);
            $this->postJson(route('orders.quickConfirm', $order->id))->assertUnprocessable();
            $this->assertEquals($state, $order->fresh()->order_status);
        }
        $transfer = $this->order($owner, ['payment_method' => 'Transfer Bank (BCA)']);
        $this->postJson(route('orders.quickConfirm', $transfer->id))->assertUnprocessable();
        $this->assertEquals('menunggu konfirmasi', $transfer->fresh()->order_status);
        $this->assertEquals('Pending', $transfer->fresh()->payment_status);
    }

    public function test_customer_cannot_confirm_orders_and_missing_order_is_not_found(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner);
        $this->actingAs($owner)->postJson(route('orders.quickConfirm', $order->id))->assertForbidden();
        $this->actingAs($this->staff())->postJson(route('orders.quickConfirm', 99999))->assertNotFound();
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
    }

    public function test_cancel_metric_failure_rolls_back_order_stock_and_stamp_and_allows_retry(): void
    {
        $owner = $this->customer();
        $metric = Pelanggan::create(['user_id' => $owner->user_id, 'name' => $owner->name, 'orders_count' => 1, 'spent' => 100000]);
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($owner, ['payment_status' => 'Paid', 'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        $armed = true;
        Event::listen('eloquent.updated: ' . Pelanggan::class, function () use (&$armed): void {
            if ($armed) {
                $armed = false;
                throw new \RuntimeException('Injected metric failure after stock restoration.');
            }
        });
        $this->actingAs($owner)->postJson(route('order.cancel', $order->id), ['cancel_reason' => 'Changed mind'])->assertStatus(500);
        $this->assertFalse($armed);
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertNull($order->fresh()->cancel_reason);
        $this->assertNull($order->fresh()->stock_restored_at);
        $this->assertEquals(3, $product->fresh()->stock);
        $this->assertEquals(1, $metric->fresh()->orders_count);
        $this->assertEquals(100000, $metric->fresh()->spent);
        $this->postJson(route('order.cancel', $order->id), ['cancel_reason' => 'Changed mind'])->assertOk();
        $this->assertEquals('batal', $order->fresh()->order_status);
        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertEquals(5, $product->fresh()->stock);
        $this->assertEquals(0, $metric->fresh()->orders_count);
        $this->assertEquals(0, $metric->fresh()->spent);
    }
}
