<?php

namespace Tests\Feature\Commerce;

use App\Mail\ReturProdukKasirMail;
use App\Models\Retur;
use Illuminate\Http\UploadedFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class CustomerReturnsTest extends CommerceTestCase
{
    public function test_completed_order_return_persists_owned_snapshot_photo_and_rejects_duplicate(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['order_status' => 'selesai', 'updated_at' => now()->subHours(23)]);
        $this->actingAs($owner)->get(route('order.return', $order))->assertOk()->assertViewHas('order', fn ($value) => $value->is($order));
        $this->postJson(route('order.return.submit', $order), [
            'reason' => 'Damaged cake', 'description' => 'Packaging crushed',
            'photo' => UploadedFile::fake()->image('evidence.png'),
        ])->assertOk()->assertJsonPath('success', true);
        $retur = Retur::sole();
        $this->assertSame($owner->user_id, $retur->user_id);
        $this->assertSame($order->order_number, $retur->order_id);
        $this->assertSame('Historical Brownies', $retur->product_name);
        $this->assertSame('Damaged cake - Packaging crushed', $retur->reason);
        $this->assertSame('New', $retur->status);
        Storage::disk('public')->assertExists(substr($retur->foto_retur, 8));
        $this->postJson(route('order.return.submit', $order), ['reason' => 'Again'])->assertStatus(400);
        $this->assertDatabaseCount('returs', 1);
        $this->get(route('order.return', $order))->assertRedirect(route('order.detail', $order));
        $this->get(route('return.detail', $retur))->assertOk()->assertViewHas('items', fn ($items) => count($items) === 1 && $items[0]['qty'] === 2 && $items[0]['subtotal'] === 100000.0);
    }

    #[DataProvider('timeBoundaries')]
    public function test_return_window_before_at_and_after_24_hours(int $seconds, bool $allowed): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['order_status' => 'selesai', 'updated_at' => now()->subSeconds($seconds)]);
        $response = $this->actingAs($owner)->postJson(route('order.return.submit', $order), ['reason' => 'Damaged']);
        $response->assertStatus($allowed ? 200 : 400);
        $this->assertDatabaseCount('returs', $allowed ? 1 : 0);
    }

    public static function timeBoundaries(): array
    {
        return [[86399, true], [86400, true], [86401, false]];
    }

    public function test_incomplete_and_foreign_orders_cannot_be_returned_or_read(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner);
        $this->actingAs($owner)->postJson(route('order.return.submit', $order), ['reason' => 'Damaged'])->assertStatus(400);
        $this->get(route('order.return', $order))->assertRedirect(route('order.detail', $order));
        $retur = Retur::create(['user_id' => $owner->user_id, 'customer_name' => $owner->nama, 'order_id' => $order->order_number, 'reason' => 'Damaged', 'product_name' => 'Brownies', 'return_date' => now(), 'status' => 'New']);
        $this->actingAs($this->customer())->get(route('return.detail', $retur))->assertNotFound();
        $this->get(route('order.return', $order))->assertNotFound();
        $this->postJson(route('order.return.submit', $order), ['reason' => 'Damaged'])->assertNotFound();
        $this->assertDatabaseCount('returs', 1);
    }

    public function test_invalid_reason_description_and_uploads_leave_no_return_or_files(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['order_status' => 'selesai']);
        $this->actingAs($owner);
        foreach ([[], ['reason' => str_repeat('a', 256)], ['reason' => 'Damage', 'description' => str_repeat('a', 1001)], ['reason' => 'Damage', 'photo' => UploadedFile::fake()->create('bad.php', 1, 'application/x-php')], ['reason' => 'Damage', 'foto_retur' => UploadedFile::fake()->image('large.jpg')->size(5121)], ['reason' => 'Damage', 'unexpected' => UploadedFile::fake()->image('other.png')]] as $payload) {
            $this->postJson(route('order.return.submit', $order), $payload)->assertUnprocessable();
        }
        $this->assertDatabaseCount('returs', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_database_failure_after_insert_rolls_back_return_and_removes_only_new_evidence(): void
    {
        $owner = $this->customer();
        $product = $this->product(['status_produk' => '7']);
        $order = $this->order($owner, [
            'order_status' => 'selesai', 'payment_status' => 'Paid',
            'items' => [['id' => $product->id_produk, 'name' => $product->nama_produk, 'price' => 50000, 'qty' => 2]],
        ]);
        $originalOrder = $order->fresh()->getAttributes();
        $originalItems = $order->itemSnapshots();
        Storage::disk('public')->put('uploads/returs/existing.png', 'existing evidence');
        $insertObserved = false;
        Event::listen('eloquent.created: '.Retur::class, function (Retur $retur) use (&$insertObserved): void {
            $this->assertDatabaseHas('returs', ['id' => $retur->id]);
            Storage::disk('public')->assertExists(substr($retur->foto_retur, 8));
            $insertObserved = true;
            DB::statement('INSERT INTO missing_return_submission_table (id) VALUES (1)');
        });

        $this->actingAs($owner)->postJson(route('order.return.submit', $order), [
            'reason' => 'Damaged', 'photo' => UploadedFile::fake()->image('evidence.png'),
        ])->assertStatus(500)->assertJsonPath('success', false);

        $this->assertTrue($insertObserved, 'The injected database failure must occur after the return was inserted.');
        $this->assertDatabaseCount('returs', 0);
        $this->assertSame(['uploads/returs/existing.png'], Storage::disk('public')->allFiles());
        $this->assertSame('existing evidence', Storage::disk('public')->get('uploads/returs/existing.png'));
        $this->assertSame($originalOrder, $order->fresh()->getAttributes());
        $this->assertSame($originalItems, $order->fresh()->itemSnapshots());
        $this->assertSame(7, $product->fresh()->stok);
        Mail::assertNothingSent();
    }

    #[DataProvider('storageFailures')]
    public function test_failed_evidence_storage_never_saves_a_return(string $failure): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['order_status' => 'selesai']);
        $publicDisk = Storage::disk('public');
        $failingDisk = Mockery::mock(FilesystemAdapter::class);
        $write = $failingDisk->shouldReceive('putFile')->once();
        if ($failure === 'false') {
            $write->andReturn(false);
        } else {
            $write->andThrow(new RuntimeException('Evidence storage unavailable.'));
        }
        Storage::shouldReceive('disk')->with('public')->andReturn($failingDisk);

        $this->actingAs($owner)->postJson(route('order.return.submit', $order), [
            'reason' => 'Damaged', 'foto_retur' => UploadedFile::fake()->image('evidence.png'),
        ])->assertStatus(500)->assertJsonPath('success', false);

        $this->assertDatabaseCount('returs', 0);
        $this->assertSame([], $publicDisk->allFiles());
        Mail::assertNothingSent();
    }

    public static function storageFailures(): array
    {
        return [['false'], ['exception']];
    }

    public function test_notification_failure_happens_after_commit_and_preserves_return_evidence_and_business_state(): void
    {
        $owner = $this->customer();
        $product = $this->product(['status_produk' => '7']);
        $order = $this->order($owner, [
            'order_status' => 'selesai', 'payment_status' => 'Paid',
            'items' => [['id' => $product->id_produk, 'name' => $product->nama_produk, 'price' => 50000, 'qty' => 2]],
        ]);
        $originalOrder = $order->fresh()->getAttributes();
        $originalItems = $order->itemSnapshots();
        $transactionLevel = DB::transactionLevel();
        $notificationObserved = false;
        config(['services.notifications.kasir_email' => 'cashier@example.test']);
        Mail::shouldReceive('to')->once()->with(['cashier@example.test'])->andReturnSelf();
        Mail::shouldReceive('send')->once()->with(Mockery::type(ReturProdukKasirMail::class))
            ->andReturnUsing(function (ReturProdukKasirMail $mail) use (&$notificationObserved, $transactionLevel): void {
                $this->assertSame($transactionLevel, DB::transactionLevel(), 'Notification must run outside the return business transaction.');
                $this->assertDatabaseHas('returs', ['id' => $mail->retur->id]);
                Storage::disk('public')->assertExists(substr($mail->retur->foto_retur, 8));
                $notificationObserved = true;
                throw new RuntimeException('Notification transport unavailable.');
            });

        $this->actingAs($owner)->postJson(route('order.return.submit', $order), [
            'reason' => 'Damaged', 'photo' => UploadedFile::fake()->image('evidence.png'),
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertTrue($notificationObserved);
        $retur = Retur::sole();
        $this->assertSame('New', $retur->status);
        Storage::disk('public')->assertExists(substr($retur->foto_retur, 8));
        $this->assertSame($originalOrder, $order->fresh()->getAttributes());
        $this->assertSame($originalItems, $order->fresh()->itemSnapshots());
        $this->assertSame(7, $product->fresh()->stok);
    }

    #[DataProvider('existingReturnStatuses')]
    public function test_existing_return_status_never_allows_resubmission(string $status): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, ['order_status' => 'selesai', 'payment_status' => 'Paid']);
        $retur = Retur::create([
            'user_id' => $owner->user_id, 'customer_name' => $owner->nama,
            'order_id' => $order->order_number, 'reason' => 'Existing return',
            'product_name' => 'Historical Brownies', 'return_date' => now()->toDateString(), 'status' => $status,
        ]);
        $originalOrder = $order->fresh()->getAttributes();

        $this->actingAs($owner)->postJson(route('order.return.submit', $order), [
            'reason' => 'Again', 'photo' => UploadedFile::fake()->image('duplicate.png'),
        ])->assertStatus(400)->assertJsonPath('message', 'Pesanan ini sudah pernah diajukan retur.');

        $this->assertDatabaseCount('returs', 1);
        $this->assertSame($status, $retur->fresh()->status);
        $this->assertSame($originalOrder, $order->fresh()->getAttributes());
        $this->assertSame([], Storage::disk('public')->allFiles());
        Mail::assertNothingSent();
    }

    public static function existingReturnStatuses(): array
    {
        return [['New'], ['Processed'], ['Accepted'], ['Rejected'], ['Done']];
    }
}
