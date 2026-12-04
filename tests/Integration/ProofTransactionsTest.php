<?php

namespace Tests\Integration;

use App\Models\Customer;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Integration\Support\ProofWorker;

class ProofTransactionsTest extends DatabaseIntegrationTestCase
{
    private string $proofRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->proofRoot = storage_path('framework/testing/disks/proof-race-'.bin2hex(random_bytes(8)));
        config(['filesystems.disks.public.root' => $this->proofRoot]);
        Storage::forgetDisk('public');
        Mail::fake();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->proofRoot)) {
                File::deleteDirectory($this->proofRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    public static function terminalRaces(): array
    {
        return [
            'confirmation beats rejection' => ['confirm', 'reject', 422],
            'confirmation beats alias rejection' => ['confirm', 'reject-alias', 422],
            'confirmation beats automatic expiry' => ['confirm', 'expire', 200],
            'confirmation beats cancellation' => ['confirm', 'cancel', 400],
            'confirmation beats upload' => ['confirm', 'upload', 422],
            'confirmation beats general update' => ['confirm', 'admin-update', 422],
            'cancellation beats confirmation' => ['cancel', 'confirm', 422],
            'cancellation beats alias confirmation' => ['cancel', 'confirm-alias', 422],
            'cancellation beats rejection' => ['cancel', 'reject', 422],
            'cancellation beats upload' => ['cancel', 'upload', 422],
            'cancellation beats general update' => ['cancel', 'admin-update', 422],
            'general cancellation beats confirmation' => ['admin-cancel', 'confirm', 422],
            'general cancellation beats rejection' => ['admin-cancel', 'reject-alias', 422],
            'cancellation beats webhook' => ['cancel', 'webhook', 200],
            'cancellation beats poll' => ['cancel', 'poll', 200],
            'rejection beats confirmation' => ['reject', 'confirm', 422],
        ];
    }

    #[DataProvider('terminalRaces')]
    public function test_waiting_route_uses_fresh_state_after_competing_action_commits(string $winner, string $waiting, int $expectedStatus): void
    {
        $ownerId = $this->buyer();
        $owner = User::findOrFail($ownerId);
        $staff = User::factory()->create(['role' => 'admin']);
        $metric = Customer::create(['user_id' => $ownerId, 'name' => $owner->nama, 'orders_count' => 1, 'spent' => 0]);
        $product = $this->product(3);
        $proof = 'bukti_pembayaran/race.jpg';
        Storage::disk('public')->put($proof, 'existing proof');
        $order = $this->order([['id' => $product->id_produk, 'name' => $product->nama_produk, 'price' => 12500, 'qty' => 2]], 'DB-PROOF-RACE', [
            'user_id' => $ownerId,
            'email_pembeli' => $owner->email,
            'payment_method' => 'Transfer Bank',
            'midtrans_order_id' => 'DB-PROOF-GATEWAY',
            'order_status' => $waiting === 'expire' ? 'menunggu pembayaran' : 'menunggu konfirmasi',
            'bukti_pembayaran' => $proof,
            'bukti_pembayaran_uploaded_at' => now(),
        ]);
        $order->forceFill(['created_at' => now()->subHours(26)])->save();
        $worker = null;

        try {
            DB::beginTransaction();
            Pesanan::lockForUpdate()->findOrFail($order->id);
            $actorId = in_array($waiting, ['cancel', 'upload', 'expire', 'poll'], true) ? $ownerId : $staff->user_id;
            $worker = ProofWorker::start($waiting, $order->id, $actorId, $this->proofRoot);
            $worker->run();
            try {
                $this->awaitConnectionRowLock($worker->connectionId(), 'pesanans');
            } catch (\PHPUnit\Framework\AssertionFailedError $error) {
                self::fail($error->getMessage().' Worker response: '.json_encode($worker->result(), JSON_THROW_ON_ERROR));
            }

            $route = match ($winner) {
                'confirm' => 'orders.confirm-proof',
                'cancel' => 'order.cancel',
                'reject' => 'orders.reject-proof',
                'admin-cancel' => 'orders.update',
            };
            $request = $this->actingAs($winner === 'cancel' ? $owner : $staff)
                ->withSession(['_token' => 'proof-race-token']);
            if ($winner === 'admin-cancel') {
                $request->putJson(route($route, $order->id), ['payment_status' => 'Pending', 'order_status' => 'batal'], ['X-CSRF-TOKEN' => 'proof-race-token'])->assertRedirect();
            } else {
                $request->postJson(route($route, $order->id), $winner === 'reject' ? ['alasan_penolakan' => 'Invalid amount'] : [], ['X-CSRF-TOKEN' => 'proof-race-token'])->assertOk();
            }
            // Deletion is postponed even when a controller transaction is nested in this transaction.
            Storage::disk('public')->assertExists($proof);
            DB::commit();

            self::assertSame($expectedStatus, $worker->result()['status']);
            $order->refresh();
            $canceled = in_array($winner, ['cancel', 'admin-cancel'], true);
            $lateSettlement = in_array($waiting, ['webhook', 'poll'], true);
            self::assertSame($winner === 'confirm' || $lateSettlement ? 'Paid' : ($winner === 'cancel' ? 'Cancelled' : 'Pending'), $order->payment_status);
            self::assertSame($canceled ? 'batal' : ($winner === 'confirm' ? 'dikemas' : 'menunggu pembayaran'), $order->order_status);
            self::assertSame($canceled ? 5 : 3, $product->fresh()->stok);
            self::assertSame($canceled, $order->stock_restored_at !== null);
            self::assertEquals($canceled ? 0 : 1, $metric->fresh()->orders_count);
            self::assertEquals($winner === 'confirm' ? 12500 : 0, $metric->fresh()->spent);
            if ($winner === 'reject') {
                self::assertNull($order->bukti_pembayaran);
                Storage::disk('public')->assertMissing($proof);
                self::assertSame([], Storage::disk('public')->allFiles());
            } else {
                self::assertSame($proof, $order->bukti_pembayaran);
                Storage::disk('public')->assertExists($proof);
                self::assertSame([$proof], Storage::disk('public')->allFiles());
            }
        } finally {
            $worker?->close();
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $metric->delete();
            $staff->delete();
        }
    }
}
