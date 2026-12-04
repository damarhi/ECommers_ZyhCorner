<?php

namespace Tests\Feature\Commerce;

use App\Mail\PesananBaruKasirMail;
use App\Models\Customer;
use App\Models\Pesanan;
use App\Models\StoreSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class PaymentProofTest extends CommerceTestCase
{
    public function test_owner_upload_replaces_old_file_and_clears_rejection(): void
    {
        $owner = $this->customer();
        Storage::disk('public')->put('bukti_pembayaran/old.jpg', 'old proof');
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank (Manual)', 'bukti_pembayaran' => 'bukti_pembayaran/old.jpg', 'catatan_verifikasi_pembayaran' => 'Bukti ditolak: Kurang nominal']);
        $this->actingAs($owner)->postJson(route('order.upload.proof', $order->id), ['bukti_pembayaran' => UploadedFile::fake()->image('proof.jpg')->size(2048)])
            ->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['proof_url', 'uploaded_at']);
        $order->refresh();
        $this->assertNotNull($order->bukti_pembayaran_uploaded_at);
        $this->assertEquals('menunggu konfirmasi', $order->order_status);
        $this->assertEquals('Pending', $order->payment_status);
        $this->assertNull($order->catatan_verifikasi_pembayaran);
        Storage::disk('public')->assertExists($order->bukti_pembayaran);
        Storage::disk('public')->assertMissing('bukti_pembayaran/old.jpg');
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public static function badProofs(): array
    {
        return ['missing' => ['missing'], 'script' => ['script'], 'wrong extension' => ['extension'], 'above 2 MB' => ['large']];
    }

    #[DataProvider('badProofs')]
    public function test_invalid_upload_keeps_existing_proof_and_order_state(string $case): void
    {
        $owner = $this->customer();
        Storage::disk('public')->put('bukti_pembayaran/existing.jpg', 'existing');
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank', 'bukti_pembayaran' => 'bukti_pembayaran/existing.jpg']);
        $image = UploadedFile::fake()->image('proof.jpg');
        $file = match ($case) {
            'script' => UploadedFile::fake()->create('proof.php', 10, 'text/plain'),
            'extension' => new UploadedFile($image->getPathname(), 'proof.php', 'image/jpeg', null, true),
            'large' => UploadedFile::fake()->image('proof.png')->size(2049),
            default => null,
        };
        $this->actingAs($owner)->postJson(route('order.upload.proof', $order->id), $file ? ['bukti_pembayaran' => $file] : [])->assertUnprocessable()->assertJsonValidationErrors('bukti_pembayaran');
        $this->assertEquals('bukti_pembayaran/existing.jpg', $order->fresh()->bukti_pembayaran);
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        Storage::disk('public')->assertExists('bukti_pembayaran/existing.jpg');
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public static function lockedProofStates(): array
    {
        return ['COD' => [['payment_method' => 'COD']], 'gateway' => [['payment_method' => 'Midtrans']], 'paid' => [['payment_status' => 'Paid']], 'canceled' => [['order_status' => 'batal']], 'packed' => [['order_status' => 'dikemas']], 'shipped' => [['order_status' => 'dikirim']], 'finished' => [['order_status' => 'selesai']]];
    }

    #[DataProvider('lockedProofStates')]
    public function test_upload_is_limited_to_unpaid_unconfirmed_manual_transfers(array $state): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, array_merge(['payment_method' => 'Transfer Bank'], $state));
        $this->actingAs($owner)->postJson(route('order.upload.proof', $order->id), ['bukti_pembayaran' => UploadedFile::fake()->image('proof.jpg')])->assertUnprocessable()->assertJsonPath('success', false);
        $this->assertNull($order->fresh()->bukti_pembayaran);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public function test_foreign_upload_and_customer_verification_are_denied_without_mutation(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank']);
        $this->actingAs($this->customer(['nama' => $owner->nama]))->postJson(route('order.upload.proof', $order->id), ['bukti_pembayaran' => UploadedFile::fake()->image('proof.jpg')])->assertNotFound();
        $this->actingAs($owner)->postJson(route('orders.confirm-proof', $order->id))->assertForbidden();
        $this->postJson(route('orders.reject-proof', $order->id), ['alasan_penolakan' => 'Forged'])->assertForbidden();
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        $this->assertNull($order->fresh()->bukti_pembayaran);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public static function verificationRoutes(): array
    {
        return ['admin canonical' => ['admin', 'orders.confirm-proof', 'orders.reject-proof'], 'cashier alias' => ['kasir', 'orders.confirmProof', 'orders.rejectProof']];
    }

    #[DataProvider('verificationRoutes')]
    public function test_staff_confirmation_is_terminal_and_repeated_actions_preserve_proof(string $role, string $confirm, string $reject): void
    {
        $product = $this->product(['status_produk' => '3']);
        Storage::disk('public')->put('bukti_pembayaran/confirm.jpg', 'proof');
        $order = $this->order($this->customer(), ['payment_method' => 'Transfer Bank', 'bukti_pembayaran' => 'bukti_pembayaran/confirm.jpg', 'bukti_pembayaran_uploaded_at' => now(), 'items' => [['id' => $product->id_produk, 'name' => $product->nama_produk, 'price' => 50000, 'qty' => 2]]]);
        $this->actingAs($this->staff($role))->postJson(route($confirm, $order->id))->assertOk()->assertJsonPath('payment_status', 'Paid')->assertJsonPath('order_status', 'dikemas');
        $this->assertNotNull($order->fresh()->catatan_verifikasi_pembayaran);
        $this->postJson(route($confirm, $order->id))->assertUnprocessable();
        $this->postJson(route($reject, $order->id), ['alasan_penolakan' => 'Too late'])->assertUnprocessable();
        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertEquals('dikemas', $order->fresh()->order_status);
        $this->assertEquals(3, $product->fresh()->stok);
        Storage::disk('public')->assertExists('bukti_pembayaran/confirm.jpg');
    }

    public function test_rejection_deletes_proof_displays_reason_and_allows_new_upload(): void
    {
        $owner = $this->customer();
        Storage::disk('public')->put('bukti_pembayaran/reject.jpg', 'proof');
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank (BCA)', 'bukti_pembayaran' => 'bukti_pembayaran/reject.jpg', 'bukti_pembayaran_uploaded_at' => now()]);
        $this->actingAs($this->staff('kasir'))->postJson(route('orders.reject-proof', $order->id), ['alasan_penolakan' => '<b>Nominal transfer tidak sesuai.</b>'])->assertOk()->assertJsonPath('order_status', 'menunggu pembayaran');
        $order->refresh();
        $this->assertNull($order->bukti_pembayaran);
        $this->assertNull($order->bukti_pembayaran_uploaded_at);
        $this->assertEquals('Pending', $order->payment_status);
        $this->assertStringContainsString('Nominal transfer tidak sesuai.', $order->catatan_verifikasi_pembayaran);
        Storage::disk('public')->assertMissing('bukti_pembayaran/reject.jpg');
        $this->postJson(route('orders.confirm-proof', $order->id))->assertUnprocessable();
        foreach ([route('order.success', ['order_id' => $order->id]), route('order.detail', $order->id)] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertSee('Nominal transfer tidak sesuai.')->assertSee('Upload Ulang');
        }
        $this->get(route('order.history'))->assertOk()->assertSee('Upload Ulang');
        $this->postJson(route('order.upload.proof', $order->id), ['bukti_pembayaran' => UploadedFile::fake()->image('new-proof.png')])->assertOk();
        $this->assertNull($order->fresh()->catatan_verifikasi_pembayaran);
        Storage::disk('public')->assertExists($order->fresh()->bukti_pembayaran);
    }

    public static function invalidReasons(): array
    {
        return ['missing' => [null], 'empty' => [''], 'too long' => [str_repeat('A', 256)]];
    }

    #[DataProvider('invalidReasons')]
    public function test_rejection_requires_reason_and_does_not_remove_proof(mixed $reason): void
    {
        Storage::disk('public')->put('bukti_pembayaran/keep.jpg', 'proof');
        $order = $this->order($this->customer(), ['payment_method' => 'Transfer Bank', 'bukti_pembayaran' => 'bukti_pembayaran/keep.jpg']);
        $this->actingAs($this->staff())->postJson(route('orders.reject-proof', $order->id), ['alasan_penolakan' => $reason])->assertUnprocessable()->assertJsonValidationErrors('alasan_penolakan');
        Storage::disk('public')->assertExists('bukti_pembayaran/keep.jpg');
        $this->assertEquals('Pending', $order->fresh()->payment_status);
    }

    public function test_canceled_order_cannot_be_confirmed_or_rejected_and_missing_proof_cannot_be_confirmed(): void
    {
        $owner = $this->customer();
        $canceled = $this->order($owner, ['payment_method' => 'Transfer Bank', 'order_status' => 'batal', 'bukti_pembayaran' => 'bukti_pembayaran/canceled.jpg']);
        Storage::disk('public')->put($canceled->bukti_pembayaran, 'proof');
        $this->actingAs($this->staff())->postJson(route('orders.confirm-proof', $canceled->id))->assertUnprocessable();
        $this->postJson(route('orders.reject-proof', $canceled->id), ['alasan_penolakan' => 'Rejected'])->assertUnprocessable();
        $missing = $this->order($owner, ['payment_method' => 'Transfer Bank']);
        $this->postJson(route('orders.confirm-proof', $missing->id))->assertUnprocessable();
        $this->assertEquals('batal', $canceled->fresh()->order_status);
        Storage::disk('public')->assertExists($canceled->bukti_pembayaran);
    }

    public function test_customer_pages_show_configured_bank_account(): void
    {
        StoreSetting::set('bank_name', 'Commerce Bank');
        StoreSetting::set('bank_account_number', '8295-0192-38');
        StoreSetting::set('bank_account_holder', 'COMMERCE BAKERY');
        $owner = $this->customer();
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank']);
        foreach ([route('order.success', ['order_id' => $order->id]), route('order.detail', $order->id)] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertSee('8295-0192-38')->assertSee('COMMERCE BAKERY');
        }
    }

    #[DataProvider('verificationRoutes')]
    public function test_confirmation_metric_failure_rolls_back_order_and_metric_and_keeps_proof(string $role, string $confirm, string $reject): void
    {
        $owner = $this->customer();
        $metric = Customer::create(['user_id' => $owner->user_id, 'name' => $owner->nama, 'orders_count' => 7, 'spent' => 123]);
        Storage::disk('public')->put('bukti_pembayaran/atomic.jpg', 'proof');
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank', 'bukti_pembayaran' => 'bukti_pembayaran/atomic.jpg']);
        $armed = true;
        Event::listen('eloquent.updated: ' . Customer::class, function () use (&$armed): void {
            if ($armed) {
                $armed = false;
                throw new \RuntimeException('Injected metric failure.');
            }
        });
        $this->actingAs($this->staff($role))->postJson(route($confirm, $order->id))->assertStatus(500);
        $this->assertFalse($armed);
        $this->assertEquals('Pending', $order->fresh()->payment_status);
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
        $this->assertNull($order->fresh()->catatan_verifikasi_pembayaran);
        $this->assertEquals(7, $metric->fresh()->orders_count);
        $this->assertEquals(123, $metric->fresh()->spent);
        Storage::disk('public')->assertExists('bukti_pembayaran/atomic.jpg');
        $this->postJson(route($confirm, $order->id))->assertOk();
        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertEquals(100000, $metric->fresh()->spent);
    }

    #[DataProvider('verificationRoutes')]
    public function test_rejection_db_failure_preserves_proof_reference_and_file(string $role, string $confirm, string $reject): void
    {
        Storage::disk('public')->put('bukti_pembayaran/atomic.jpg', 'proof');
        $order = $this->order($this->customer(), ['payment_method' => 'Transfer Bank', 'bukti_pembayaran' => 'bukti_pembayaran/atomic.jpg', 'bukti_pembayaran_uploaded_at' => now()]);
        $armed = true;
        Event::listen('eloquent.updated: ' . Pesanan::class, function (Pesanan $updated) use (&$armed, $order): void {
            if ($armed && $updated->id === $order->id) {
                $armed = false;
                throw new \RuntimeException('Injected proof update failure.');
            }
        });
        $this->actingAs($this->staff($role))->postJson(route($reject, $order->id), ['alasan_penolakan' => 'Wrong amount'])->assertStatus(500);
        $this->assertFalse($armed);
        $this->assertEquals('bukti_pembayaran/atomic.jpg', $order->fresh()->bukti_pembayaran);
        $this->assertNotNull($order->fresh()->bukti_pembayaran_uploaded_at);
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
        $this->assertNull($order->fresh()->catatan_verifikasi_pembayaran);
        Storage::disk('public')->assertExists('bukti_pembayaran/atomic.jpg');
        $this->postJson(route($reject, $order->id), ['alasan_penolakan' => 'Wrong amount'])->assertOk();
        Storage::disk('public')->assertMissing('bukti_pembayaran/atomic.jpg');
    }

    public function test_upload_db_failure_removes_new_file_but_preserves_old_proof_and_allows_retry(): void
    {
        $owner = $this->customer();
        Storage::disk('public')->put('bukti_pembayaran/old.jpg', 'old proof');
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank', 'bukti_pembayaran' => 'bukti_pembayaran/old.jpg', 'catatan_verifikasi_pembayaran' => 'Bukti ditolak: Old note']);
        $armed = true;
        Event::listen('eloquent.updated: ' . Pesanan::class, function (Pesanan $updated) use (&$armed, $order): void {
            if ($armed && $updated->id === $order->id) {
                $armed = false;
                throw new \RuntimeException('Injected proof update failure.');
            }
        });
        $this->actingAs($owner)->postJson(route('order.upload.proof', $order->id), ['bukti_pembayaran' => UploadedFile::fake()->image('new.jpg')])->assertStatus(500);
        $this->assertFalse($armed);
        $this->assertEquals('bukti_pembayaran/old.jpg', $order->fresh()->bukti_pembayaran);
        $this->assertEquals('Bukti ditolak: Old note', $order->fresh()->catatan_verifikasi_pembayaran);
        $this->assertNull($order->fresh()->bukti_pembayaran_uploaded_at);
        $this->assertEquals(['bukti_pembayaran/old.jpg'], Storage::disk('public')->allFiles());
        Mail::assertNothingSent();
        $this->postJson(route('order.upload.proof', $order->id), ['bukti_pembayaran' => UploadedFile::fake()->image('retry.jpg')])->assertOk();
        $this->assertCount(1, Storage::disk('public')->allFiles());
        Storage::disk('public')->assertExists($order->fresh()->bukti_pembayaran);
        Storage::disk('public')->assertMissing('bukti_pembayaran/old.jpg');
    }

    public function test_upload_notification_failure_keeps_committed_new_proof(): void
    {
        config(['services.notifications.kasir_email' => 'cashier@example.test']);
        Mail::shouldReceive('to')->once()->with(['cashier@example.test'])->andReturnSelf();
        Mail::shouldReceive('send')->once()->with(\Mockery::type(PesananBaruKasirMail::class))->andThrow(new \RuntimeException('Mail unavailable.'));
        $owner = $this->customer();
        $order = $this->order($owner, ['payment_method' => 'Transfer Bank']);
        $this->actingAs($owner)->postJson(route('order.upload.proof', $order->id), ['bukti_pembayaran' => UploadedFile::fake()->image('proof.jpg')])->assertOk();
        $this->assertEquals('menunggu konfirmasi', $order->fresh()->order_status);
        $this->assertNotNull($order->fresh()->bukti_pembayaran_uploaded_at);
        Storage::disk('public')->assertExists($order->fresh()->bukti_pembayaran);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    #[DataProvider('verificationRoutes')]
    public function test_processed_unpaid_order_cannot_be_reopened_by_proof_action(string $role, string $confirm, string $reject): void
    {
        $this->actingAs($this->staff($role));
        foreach (['dikemas', 'dikirim', 'selesai'] as $state) {
            $order = $this->order($this->customer(), ['payment_method' => 'Transfer Bank', 'order_status' => $state, 'bukti_pembayaran' => 'bukti_pembayaran/processed.jpg']);
            Storage::disk('public')->put($order->bukti_pembayaran, 'proof');
            $this->postJson(route($confirm, $order->id))->assertUnprocessable();
            $this->postJson(route($reject, $order->id), ['alasan_penolakan' => 'Too late'])->assertUnprocessable();
            $this->assertEquals($state, $order->fresh()->order_status);
            $this->assertEquals('Pending', $order->fresh()->payment_status);
            Storage::disk('public')->assertExists($order->bukti_pembayaran);
        }
    }
}
