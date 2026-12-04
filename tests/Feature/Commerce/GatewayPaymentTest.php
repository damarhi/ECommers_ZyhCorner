<?php

namespace Tests\Feature\Commerce;

use App\Mail\SuratPesananBaruKasir;
use App\Models\Pelanggan;
use App\Models\Produk;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;

class GatewayPaymentTest extends CommerceTestCase
{
    public static function rejectedSignatures(): array
    {
        return ['no key' => ['', 'invalid'], 'mock key' => ['mock', 'invalid'], 'demo key' => ['sandbox-demo', 'invalid'], 'empty signature' => ['SB-test', ''], 'wrong signature' => ['SB-test', 'invalid']];
    }

    #[DataProvider('rejectedSignatures')]
    public function test_unauthenticated_webhook_rejects_invalid_signature_without_mutation(string $key, string $signature): void
    {
        $order = $this->order($this->customer());
        config(['services.midtrans.server_key' => $key]);
        $this->postJson(route('midtrans.callback'), ['order_id' => $order->order_number, 'status_code' => '200', 'gross_amount' => '100000.00', 'signature_key' => $signature, 'transaction_status' => 'settlement'])->assertForbidden()->assertJsonPath('message', 'Invalid signature');
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
    }

    public static function amountTolerance(): array
    {
        return ['under by less than one' => ['99999.01', 200], 'over by less than one' => ['100000.99', 200], 'under by one' => ['99999.00', 400], 'over by one' => ['100001.00', 400]];
    }

    #[DataProvider('amountTolerance')]
    public function test_signed_amount_must_match_server_total_with_established_rounding_tolerance(string $amount, int $status): void
    {
        $order = $this->order($this->customer());
        $this->postJson(route('midtrans.callback'), $this->gatewayCallback($order, 'settlement', ['gross_amount' => $amount]))->assertStatus($status);
        $this->assertEquals($status === 200 ? 'Paid' : 'Pending', $order->fresh()->payment_status);
    }

    public static function paymentEvents(): array
    {
        return [
            'settlement' => ['settlement', 'qris', 'accept', 'Paid', 'menunggu konfirmasi'],
            'card accepted' => ['capture', 'credit_card', 'accept', 'Paid', 'menunggu konfirmasi'],
            'card challenged' => ['capture', 'credit_card', 'challenge', 'Pending', 'menunggu pembayaran'],
            'pending' => ['pending', 'qris', 'accept', 'Pending', 'menunggu pembayaran'],
            'deny' => ['deny', 'qris', 'accept', 'Failed', 'batal'],
            'expire' => ['expire', 'qris', 'accept', 'Failed', 'batal'],
            'cancel' => ['cancel', 'qris', 'accept', 'Failed', 'batal'],
            'unknown' => ['unrecognized', 'qris', 'accept', 'Pending', 'menunggu pembayaran'],
        ];
    }

    #[DataProvider('paymentEvents')]
    public function test_webhook_maps_payment_state_without_double_deduction_and_restores_failures_once(string $event, string $type, string $fraud, string $payment, string $state): void
    {
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($this->customer(), ['payment_method' => 'Midtrans', 'order_status' => 'menunggu pembayaran', 'items' => [['id' => $product->product_id, 'qty' => 2, 'price' => 50000, 'name' => $product->product_name]]]);
        $payload = $this->gatewayCallback($order, $event, ['payment_type' => $type, 'fraud_status' => $fraud]);
        $this->postJson(route('midtrans.callback'), $payload)->assertOk()->assertJsonPath('message', 'Callback processed successfully');
        $this->postJson(route('midtrans.callback'), $payload)->assertOk();
        $this->assertEquals($payment, $order->fresh()->payment_status);
        $this->assertEquals($state, $order->fresh()->order_status);
        $this->assertEquals($payment === 'Failed' ? 5 : 3, $product->fresh()->stock);
        if ($payment === 'Failed') {
            $this->assertNotNull($order->fresh()->stock_restored_at);
            Produk::restoreStockForOrder($order->fresh());
            $this->assertEquals(5, $product->fresh()->stock);
        }
    }

    public function test_paid_order_ignores_late_pending_expiry_cancel_and_duplicate_settlement(): void
    {
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($this->customer(), ['items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        $this->postJson(route('midtrans.callback'), $this->gatewayCallback($order, 'settlement'))->assertOk();
        foreach (['pending', 'expire', 'cancel', 'settlement'] as $event) {
            $this->postJson(route('midtrans.callback'), $this->gatewayCallback($order, $event))->assertOk();
            $this->assertEquals('Paid', $order->fresh()->payment_status);
            $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
        }
        $this->assertNull($order->fresh()->stock_restored_at);
        $this->assertEquals(3, $product->fresh()->stock);
    }

    public function test_retry_gateway_identifier_maps_to_the_exact_order_and_unknown_order_is_rejected(): void
    {
        $owner = $this->customer();
        $other = $this->order($owner, ['order_number' => '#RETRY']);
        $target = $this->order($owner, ['order_number' => '#RETRY-LONG', 'midtrans_order_id' => 'RETRY-LONG-12345']);
        $this->postJson(route('midtrans.callback'), $this->gatewayCallback($target, 'settlement'))->assertOk();
        $this->assertEquals('Paid', $target->fresh()->payment_status);
        $this->assertEquals('Pending', $other->fresh()->payment_status);
        $this->postJson(route('midtrans.callback'), $this->gatewayCallback($target, 'settlement', ['order_id' => 'ABSENT']))->assertNotFound();
    }

    public function test_owner_gets_gateway_token_from_server_total_and_reuses_it(): void
    {
        config(['services.midtrans.server_key' => 'SB-commerce-test-key', 'services.midtrans.is_production' => true]);
        Http::fake(['https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'commerce-snap-token'])]);
        $owner = $this->customer();
        $order = $this->order($owner, ['order_number' => '#TOKEN123', 'payment_method' => 'Midtrans']);
        $this->actingAs($owner)->getJson(route('order.pay', $order->id))->assertOk()->assertJsonPath('snap_token', 'commerce-snap-token');
        $this->getJson(route('order.pay', $order->id))->assertOk()->assertJsonPath('snap_token', 'commerce-snap-token');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['transaction_details']['order_id'] === 'TOKEN123' && $request['transaction_details']['gross_amount'] === 100000 && $request['customer_details']['email'] === $owner->email);
        $this->assertEquals('TOKEN123', $order->fresh()->midtrans_order_id);
    }

    public function test_token_provider_failure_does_not_mutate_order(): void
    {
        config(['services.midtrans.server_key' => 'SB-commerce-test-key']);
        Http::fake(['https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['error_messages' => ['Service unavailable']], 503)]);
        $owner = $this->customer();
        $order = $this->order($owner);
        $this->actingAs($owner)->getJson(route('order.pay', $order->id))->assertStatus(500)->assertJsonPath('success', false);
        $this->assertNull($order->fresh()->snap_token);
        $this->assertEquals('Pending', $order->fresh()->payment_status);
    }

    public function test_missing_gateway_key_fails_closed_and_paid_or_canceled_orders_cannot_get_tokens(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner);
        $this->actingAs($owner)->getJson(route('order.pay', $order->id))->assertStatus(500);
        foreach ([['payment_status' => 'Paid'], ['order_status' => 'batal']] as $state) {
            $locked = $this->order($owner, $state);
            $this->getJson(route('order.pay', $locked->id))->assertStatus(400)->assertJsonPath('success', false);
        }
        Http::assertNothingSent();
    }

    public static function polledStatuses(): array
    {
        return ['settlement' => ['settlement', 'Paid'], 'expire' => ['expire', 'Failed'], 'pending' => ['pending', 'Pending']];
    }

    #[DataProvider('polledStatuses')]
    public function test_payment_poll_matches_gateway_state_and_preserves_inventory(string $event, string $expected): void
    {
        config(['services.midtrans.server_key' => 'SB-commerce-test-key']);
        Http::fake(['https://api.sandbox.midtrans.com/v2/POLL/status' => Http::response(['transaction_status' => $event, 'gross_amount' => '100000.00'])]);
        $owner = $this->customer();
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($owner, ['midtrans_order_id' => 'POLL', 'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        $this->actingAs($owner)->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', $expected);
        $this->assertEquals($expected, $order->fresh()->payment_status);
        $this->assertEquals($expected === 'Failed' ? 5 : 3, $product->fresh()->stock);
    }

    public function test_foreign_token_and_poll_requests_do_not_contact_provider(): void
    {
        $order = $this->order($this->customer());
        $this->actingAs($this->customer())->getJson(route('order.pay', $order->id))->assertNotFound();
        $this->getJson(route('order.checkPayment', $order->id))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_poll_amount_mismatch_or_provider_failure_preserves_pending_state(): void
    {
        config(['services.midtrans.server_key' => 'SB-commerce-test-key']);
        Http::fake(['https://api.sandbox.midtrans.com/v2/POLL/status' => Http::sequence()->push(['transaction_status' => 'settlement', 'gross_amount' => '1.00'])->pushStatus(503)]);
        $owner = $this->customer();
        $order = $this->order($owner, ['midtrans_order_id' => 'POLL']);
        $this->actingAs($owner)->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', 'Pending');
        $this->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', 'Pending');
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        $this->assertNull($order->fresh()->stock_restored_at);
    }

    public static function canceledPaymentEvents(): array
    {
        return ['owner settlement' => ['owner', 'settlement'], 'expired settlement' => ['expire', 'settlement'], 'gateway canceled capture' => ['cancel', 'capture']];
    }

    #[DataProvider('canceledPaymentEvents')]
    public function test_late_payment_is_recorded_once_without_reopening_canceled_order(string $cancellation, string $event): void
    {
        $owner = $this->customer();
        $this->staff('kasir');
        $metric = Pelanggan::create(['user_id' => $owner->user_id, 'name' => $owner->name, 'orders_count' => 1, 'spent' => 0]);
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($owner, ['payment_method' => 'Midtrans', 'order_status' => 'menunggu pembayaran', 'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        if ($cancellation === 'owner') {
            $this->actingAs($owner)->postJson(route('order.cancel', $order->id))->assertOk();
        } else {
            $this->postJson(route('midtrans.callback'), $this->gatewayCallback($order, $cancellation))->assertOk();
        }
        $restoredAt = $order->fresh()->stock_restored_at;
        $this->assertNotNull($restoredAt);
        $canceledPayment = $order->fresh()->payment_status;
        $this->postJson(route('midtrans.callback'), $this->gatewayCallback($order, 'pending'))->assertOk();
        $this->assertEquals('batal', $order->fresh()->order_status);
        $this->assertEquals($canceledPayment, $order->fresh()->payment_status);
        $this->assertEquals(5, $product->fresh()->stock);
        foreach ([$event, $event, 'pending', 'expire', 'cancel'] as $status) {
            $this->postJson(route('midtrans.callback'), $this->gatewayCallback($order, $status, ['payment_type' => 'credit_card']))->assertOk();
            $this->assertEquals('Paid', $order->fresh()->payment_status);
            $this->assertEquals('batal', $order->fresh()->order_status);
            $this->assertEquals($restoredAt, $order->fresh()->stock_restored_at);
            $this->assertEquals(5, $product->fresh()->stock);
        }
        $this->assertEquals(0, $metric->fresh()->orders_count);
        $this->assertEquals(0, $metric->fresh()->spent);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_poll_late_settlement_preserves_cancellation_committed_during_provider_request(): void
    {
        $owner = $this->customer();
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($owner, ['payment_method' => 'Midtrans', 'midtrans_order_id' => 'POLL', 'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        config(['services.midtrans.server_key' => 'SB-commerce-test-key']);
        Http::fake(function () use ($order) {
            $order->update(['order_status' => 'batal', 'payment_status' => 'Cancelled']);
            Produk::restoreStockForOrder($order);
            return Http::response(['transaction_status' => 'settlement', 'gross_amount' => '100000.00']);
        });
        $this->actingAs($owner)->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', 'Paid');
        $this->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', 'Paid');
        Http::assertSentCount(1);
        $this->assertEquals('batal', $order->fresh()->order_status);
        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertEquals(5, $product->fresh()->stock);
        Mail::assertNothingSent();
    }

    public function test_poll_expiry_cannot_overwrite_payment_confirmed_during_provider_request(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['midtrans_order_id' => 'POLL']);
        config(['services.midtrans.server_key' => 'SB-commerce-test-key']);
        Http::fake(function () use ($order) {
            $order->update(['payment_status' => 'Paid', 'order_status' => 'dikemas']);
            return Http::response(['transaction_status' => 'expire', 'gross_amount' => '100000.00']);
        });
        $this->actingAs($owner)->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', 'Paid');
        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertEquals('dikemas', $order->fresh()->order_status);
        $this->assertNull($order->fresh()->stock_restored_at);
    }

    public static function atomicGatewayEvents(): array
    {
        return ['webhook settlement' => ['webhook', 'settlement'], 'webhook expiry' => ['webhook', 'expire'], 'poll settlement' => ['poll', 'settlement'], 'poll expiry' => ['poll', 'expire']];
    }

    #[DataProvider('atomicGatewayEvents')]
    public function test_gateway_metric_failure_rolls_back_payment_stock_and_stamp_and_allows_retry(string $source, string $event): void
    {
        $owner = $this->customer();
        $metric = Pelanggan::create(['user_id' => $owner->user_id, 'name' => $owner->name, 'orders_count' => 7, 'spent' => 123]);
        $product = $this->product(['product_status' => '3']);
        $order = $this->order($owner, ['midtrans_order_id' => 'POLL', 'order_status' => 'menunggu pembayaran', 'items' => [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 50000, 'qty' => 2]]]);
        $armed = true;
        Event::listen('eloquent.updated: ' . Pelanggan::class, function () use (&$armed): void {
            if ($armed) {
                $armed = false;
                throw new \RuntimeException('Injected metric write failure.');
            }
        });
        $payload = $this->gatewayCallback($order, $event);
        Http::fake(['*' => Http::response(['transaction_status' => $event, 'gross_amount' => '100000.00'])]);
        if ($source === 'webhook') {
            $this->postJson(route('midtrans.callback'), $payload)->assertStatus(500);
        } else {
            $this->actingAs($owner)->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', 'Pending');
        }
        $this->assertFalse($armed);
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        $this->assertEquals('menunggu pembayaran', $order->fresh()->order_status);
        $this->assertNull($order->fresh()->stock_restored_at);
        $this->assertEquals(3, $product->fresh()->stock);
        $this->assertEquals(7, $metric->fresh()->orders_count);
        $this->assertEquals(123, $metric->fresh()->spent);
        if ($source === 'webhook') {
            $this->postJson(route('midtrans.callback'), $payload)->assertOk();
        } else {
            $this->getJson(route('order.checkPayment', $order->id))->assertOk();
        }
        $this->assertEquals($event === 'settlement' ? 'Paid' : 'Failed', $order->fresh()->payment_status);
        $this->assertEquals($event === 'settlement' ? 3 : 5, $product->fresh()->stock);
    }

    public function test_notification_failure_does_not_undo_settlement_and_duplicate_does_not_resend(): void
    {
        config(['services.notifications.kasir_email' => 'cashier@example.test']);
        Mail::shouldReceive('to')->once()->with(['cashier@example.test'])->andReturnSelf();
        Mail::shouldReceive('send')->once()->with(\Mockery::type(SuratPesananBaruKasir::class))->andThrow(new \RuntimeException('Mail unavailable.'));
        $order = $this->order($this->customer());
        $payload = $this->gatewayCallback($order, 'settlement');
        $this->postJson(route('midtrans.callback'), $payload)->assertOk();
        $this->postJson(route('midtrans.callback'), $payload)->assertOk();
        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
    }

    public function test_polled_card_challenge_keeps_existing_pending_order_state(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['midtrans_order_id' => 'POLL']);
        config(['services.midtrans.server_key' => 'SB-commerce-test-key']);
        Http::fake(['*' => Http::response(['transaction_status' => 'capture', 'fraud_status' => 'challenge', 'gross_amount' => '100000.00'])]);
        $this->actingAs($owner)->getJson(route('order.checkPayment', $order->id))->assertOk()->assertJsonPath('status', 'Pending');
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
        $this->assertNull($order->fresh()->stock_restored_at);
        Mail::assertNothingSent();
    }
}
