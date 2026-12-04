<?php

namespace Tests\Integration;

use App\Mail\SuratReturProdukKasir;
use App\Models\Pesanan;
use App\Models\Retur;
use App\Models\Pengguna;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Integration\Support\ReturnSubmissionWorker;

final class ReturnSubmissionTransactionsTest extends DatabaseIntegrationTestCase
{
    private array $returnOrderNumbers = [];

    private ?string $evidenceRoot = null;

    protected function tearDown(): void
    {
        try {
            if ($this->app !== null) {
                while (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                Retur::whereIn('order_id', $this->returnOrderNumbers)->delete();
                if ($this->evidenceRoot !== null) {
                    Storage::disk('public')->deleteDirectory('');
                    @rmdir($this->evidenceRoot);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_two_simultaneous_owned_return_requests_create_exactly_one_return(): void
    {
        $product = $this->product(7);
        $order = $this->returnableOrder([['id' => $product->product_id, 'name' => 'Historical cake', 'qty' => 2, 'price' => 12500]]);
        $originalOrder = $order->fresh()->getAttributes();
        $originalItems = $order->itemSnapshots();
        $workers = [];

        try {
            DB::beginTransaction();
            Pesanan::whereKey($order->id)->lockForUpdate()->firstOrFail();
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $worker = ReturnSubmissionWorker::start($order->id, $order->user_id, now()->toDateTimeString());
                $workers[] = $worker;
                $worker->run();
                try {
                    $this->awaitConnectionRowLock($worker->connectionId(), 'pesanan');
                } catch (\PHPUnit\Framework\AssertionFailedError $error) {
                    self::fail($error->getMessage().' Request result: '.json_encode($worker->result(), JSON_THROW_ON_ERROR));
                }
            }
            DB::commit();

            $results = array_map(static fn (ReturnSubmissionWorker $worker): array => $worker->result(), $workers);
            $statuses = array_column($results, 'status');
            sort($statuses);
            self::assertSame([200, 400], $statuses);
            foreach ($results as $result) {
                self::assertSame(0, $result['transaction_level']);
                self::assertSame($result['status'] === 200, $result['body']['success']);
                if ($result['status'] === 400) {
                    self::assertSame('Pesanan ini sudah pernah diajukan retur.', $result['body']['message']);
                }
            }
            $retur = Retur::where('order_id', $order->order_number)->sole();
            self::assertSame($order->user_id, $retur->user_id);
            self::assertSame('New', $retur->status);
            self::assertSame('Historical cake', $retur->product_name);
            self::assertNull($retur->return_photo);
            self::assertSame($originalOrder, $order->fresh()->getAttributes());
            self::assertSame($originalItems, $order->fresh()->itemSnapshots());
            self::assertSame(7, $product->fresh()->stock);
        } finally {
            foreach ($workers as $worker) {
                $worker->close();
            }
        }
    }

    #[DataProvider('lockedEligibilityChanges')]
    public function test_waiting_request_checks_latest_committed_eligibility_and_duplicate(string $change, string $message): void
    {
        $order = $this->returnableOrder();
        $worker = null;

        try {
            DB::beginTransaction();
            Pesanan::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($change === 'status') {
                DB::table('pesanan')->where('id', $order->id)->update(['order_status' => 'Dibatalkan']);
            } elseif ($change === 'window') {
                DB::table('pesanan')->where('id', $order->id)->update(['updated_at' => now()->subHours(25)]);
            } else {
                Retur::create([
                    'user_id' => $order->user_id, 'customer_name' => $order->customer_name,
                    'order_id' => $order->order_number, 'reason' => 'Already submitted',
                    'return_date' => now()->toDateString(), 'product_name' => 'Historical cake', 'status' => 'Rejected',
                ]);
            }
            $worker = ReturnSubmissionWorker::start($order->id, $order->user_id, now()->toDateTimeString());
            $worker->run();
            try {
                $this->awaitConnectionRowLock($worker->connectionId(), 'pesanan');
            } catch (\PHPUnit\Framework\AssertionFailedError $error) {
                self::fail($error->getMessage().' Request result: '.json_encode($worker->result(), JSON_THROW_ON_ERROR));
            }
            DB::commit();

            $result = $worker->result();
            self::assertSame(400, $result['status']);
            self::assertFalse($result['body']['success']);
            self::assertSame($message, $result['body']['message']);
            self::assertSame(0, $result['transaction_level']);
            self::assertSame($change === 'duplicate' ? 1 : 0, Retur::where('order_id', $order->order_number)->count());
            if ($change === 'duplicate') {
                self::assertSame('Rejected', Retur::where('order_id', $order->order_number)->sole()->status);
            }
        } finally {
            $worker?->close();
        }
    }

    public static function lockedEligibilityChanges(): array
    {
        return [
            ['status', 'Pengembalian hanya tersedia untuk pesanan yang sudah dikirim.'],
            ['window', 'Batas waktu pengajuan retur telah lewat (maksimal 24 jam setelah pesanan selesai).'],
            ['duplicate', 'Pesanan ini sudah pernah diajukan retur.'],
        ];
    }

    public function test_mysql_failure_after_return_insert_rolls_back_row_and_cleans_new_evidence(): void
    {
        $this->isolateEvidenceStorage();
        Mail::fake();
        $order = $this->returnableOrder();
        $originalOrder = $order->fresh()->getAttributes();
        $originalItems = $order->itemSnapshots();
        Storage::disk('public')->put('uploads/returs/existing.png', 'existing evidence');
        $insertObserved = false;
        Event::listen('eloquent.created: '.Retur::class, function (Retur $retur) use (&$insertObserved): void {
            self::assertSame(1, DB::transactionLevel());
            $this->assertDatabaseHas('retur', ['id' => $retur->id]);
            Storage::disk('public')->assertExists(substr($retur->return_photo, 8));
            $insertObserved = true;
            DB::statement('INSERT INTO missing_return_submission_table (id) VALUES (1)');
        });

        $this->actingAs(Pengguna::findOrFail($order->user_id))->postJson(route('order.return.submit', $order), [
            'reason' => 'Damaged', 'photo' => UploadedFile::fake()->image('evidence.png'),
        ])->assertStatus(500)->assertJsonPath('success', false);

        self::assertTrue($insertObserved);
        self::assertSame(0, DB::transactionLevel());
        self::assertSame(0, Retur::where('order_id', $order->order_number)->count());
        self::assertSame(['uploads/retur/existing.png'], Storage::disk('public')->allFiles());
        self::assertSame('existing evidence', Storage::disk('public')->get('uploads/returs/existing.png'));
        self::assertSame($originalOrder, $order->fresh()->getAttributes());
        self::assertSame($originalItems, $order->fresh()->itemSnapshots());
        Mail::assertNothingSent();
    }

    public function test_notification_failure_keeps_mysql_committed_return_and_photo(): void
    {
        $this->isolateEvidenceStorage();
        $order = $this->returnableOrder();
        $originalOrder = $order->fresh()->getAttributes();
        $originalItems = $order->itemSnapshots();
        $notificationObserved = false;
        config([
            'services.notifications.kasir_email' => 'cashier@example.test',
            'database.connections.return_submission_observer' => DB::connection()->getConfig(),
        ]);
        Mail::shouldReceive('to')->once()->with(['cashier@example.test'])->andReturnSelf();
        Mail::shouldReceive('send')->once()->with(Mockery::type(SuratReturProdukKasir::class))
            ->andReturnUsing(function (SuratReturProdukKasir $mail) use (&$notificationObserved): void {
                self::assertSame(0, DB::transactionLevel());
                $visible = DB::connection('return_submission_observer')->table('retur')->where('id', $mail->return->id)->first();
                self::assertNotNull($visible, 'A separate connection must see the committed return before notification.');
                Storage::disk('public')->assertExists(substr($visible->return_photo, 8));
                $notificationObserved = true;
                throw new RuntimeException('Notification transport unavailable.');
            });

        try {
            $this->actingAs(Pengguna::findOrFail($order->user_id))->postJson(route('order.return.submit', $order), [
                'reason' => 'Damaged', 'photo' => UploadedFile::fake()->image('evidence.png'),
            ])->assertOk()->assertJsonPath('success', true);

            self::assertTrue($notificationObserved);
            $retur = Retur::where('order_id', $order->order_number)->sole();
            self::assertSame('New', $retur->status);
            Storage::disk('public')->assertExists(substr($retur->return_photo, 8));
            self::assertSame($originalOrder, $order->fresh()->getAttributes());
            self::assertSame($originalItems, $order->fresh()->itemSnapshots());
        } finally {
            DB::disconnect('return_submission_observer');
        }
    }

    private function returnableOrder(array $items = [['name' => 'Historical cake', 'qty' => 1, 'price' => 12500]]): Pesanan
    {
        $order = $this->order($items, 'DB-RETURN-SUBMISSION', [
            'user_id' => $this->buyer(), 'order_status' => 'selesai', 'payment_status' => 'Paid',
        ]);
        $this->returnOrderNumbers[] = $order->order_number;

        return $order;
    }

    private function isolateEvidenceStorage(): void
    {
        $this->evidenceRoot = sys_get_temp_dir().'/zyh-return-submission-'.bin2hex(random_bytes(8));
        config(['filesystems.disks.public' => ['driver' => 'local', 'root' => $this->evidenceRoot, 'throw' => true]]);
        Storage::forgetDisk('public');
    }
}
