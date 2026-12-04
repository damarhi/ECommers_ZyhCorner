<?php

namespace Tests\Integration;

use App\Models\Produk;
use App\Models\Pengguna;
use DomainException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Integration\Support\StockWorker;

final class StockTransactionsTest extends DatabaseIntegrationTestCase
{
    public function test_competing_orders_cannot_both_buy_the_last_stock(): void
    {
        $product = $this->product(3);
        $items = [['id' => $product->product_id, 'name' => $product->product_name, 'price' => 12500, 'qty' => 3]];
        $firstOrder = $this->order($items, 'DB-RACE-FIRST');
        $secondOrder = $this->order($items, 'DB-RACE-SECOND');
        $workers = [];

        try {
            DB::beginTransaction();
            Produk::whereKey($product->product_id)->lockForUpdate()->firstOrFail();
            foreach ([$firstOrder, $secondOrder] as $order) {
                $worker = StockWorker::start('reduce', $order->id);
                $workers[] = $worker;
                $worker->run();
                $this->awaitRowLock($worker, 'produk');
            }
            DB::commit();

            $results = array_map(static fn (StockWorker $worker): array => $worker->result(), $workers);
            $outcomes = array_column($results, 'outcome');
            sort($outcomes);
            self::assertSame(['committed', 'rejected'], $outcomes);
            $rejection = array_values(array_filter($results, static fn (array $result): bool => $result['outcome'] === 'rejected'))[0];
            self::assertSame(DomainException::class, $rejection['exception']);
            self::assertStringContainsString('tidak mencukupi', $rejection['message']);
            self::assertSame(0, $product->fresh()->stock);
            self::assertNull($firstOrder->fresh()->stock_restored_at);
            self::assertNull($secondOrder->fresh()->stock_restored_at);
        } finally {
            foreach ($workers as $worker) {
                $worker->close();
            }
        }
    }

    public function test_concurrent_restorations_of_the_same_order_restore_each_item_only_once(): void
    {
        $first = $this->product(7);
        $second = $this->product(4);
        $order = $this->order([
            ['id' => $first->product_id, 'name' => $first->product_name, 'price' => 12500, 'qty' => 1],
            ['id' => $first->product_id, 'name' => $first->product_name, 'price' => 12500, 'qty' => 2],
            ['id' => $second->product_id, 'name' => $second->product_name, 'price' => 12500, 'qty' => 2],
        ]);
        Produk::reduceStockForOrder($order);
        self::assertSame(4, $first->fresh()->stock);
        self::assertSame(2, $second->fresh()->stock);
        $workers = [];

        try {
            DB::beginTransaction();
            DB::table('pesanan')->where('id', $order->id)->lockForUpdate()->first();
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $worker = StockWorker::start('restore', $order->id);
                $workers[] = $worker;
                $worker->run();
                $this->awaitRowLock($worker, 'pesanan');
            }
            DB::commit();

            foreach ($workers as $worker) {
                self::assertSame('committed', $worker->result()['outcome']);
            }
            self::assertSame(7, $first->fresh()->stock);
            self::assertSame(4, $second->fresh()->stock);
            $stamp = $order->fresh()->stock_restored_at;
            self::assertNotNull($stamp);

            // This instance predates both workers; the persisted guard, not its stale state, wins.
            Produk::restoreStockForOrder($order);
            self::assertSame(7, $first->fresh()->stock);
            self::assertSame(4, $second->fresh()->stock);
            self::assertTrue($stamp->equalTo($order->fresh()->stock_restored_at));
        } finally {
            foreach ($workers as $worker) {
                $worker->close();
            }
        }
    }

    public function test_sale_waiting_for_pos_restock_uses_the_committed_new_quantity(): void
    {
        $product = $this->product(2);
        $order = $this->order([['id' => $product->product_id, 'name' => $product->product_name, 'price' => 12500, 'qty' => 4]]);
        $staffId = $this->buyer();
        DB::table('pengguna')->where('user_id', $staffId)->update(['role' => 'admin']);
        $worker = null;

        try {
            DB::beginTransaction();
            Produk::whereKey($product->product_id)->lockForUpdate()->firstOrFail();
            $worker = StockWorker::start('reduce', $order->id);
            $worker->run();
            $this->awaitRowLock($worker, 'produk');

            $this->actingAs(Pengguna::findOrFail($staffId))
                ->withSession(['_token' => 'integration-restock-token'])
                ->postJson(route('pos.add-stock', $product->product_id), [
                    'additional_stock' => 5,
                ], ['X-CSRF-TOKEN' => 'integration-restock-token'])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('new_stock', 7);
            DB::commit();

            self::assertSame('committed', $worker->result()['outcome']);
            self::assertSame(3, $product->fresh()->stock);
        } finally {
            $worker?->close();
        }
    }

    public static function failedLaterItem(): array
    {
        return [['insufficient'], ['missing']];
    }

    #[DataProvider('failedLaterItem')]
    public function test_later_item_failure_rolls_back_earlier_stock_and_the_enclosing_order(string $failure): void
    {
        $first = $this->product(8);
        $second = $this->product(1);
        if ($failure === 'missing') {
            $second->delete();
        }
        $orderNumber = 'DB-ROLLBACK-'.$failure;

        try {
            DB::transaction(function () use ($first, $second, $orderNumber, $failure): void {
                // A deleted product cannot be linked from a new detail, so the missing-product
                // race must be detected while reducing the checkout quantities before insertion.
                if ($failure === 'missing') {
                    $this->order([], $orderNumber);
                    Produk::reduceStockForQuantities([$first->product_id => 3, $second->product_id => 2]);

                    return;
                }

                $order = $this->order([
                    ['id' => $first->product_id, 'name' => $first->product_name, 'price' => 12500, 'qty' => 3],
                    ['id' => $second->product_id, 'name' => $second->product_name, 'price' => 12500, 'qty' => 2],
                ], $orderNumber);
                Produk::reduceStockForOrder($order);
            });
            self::fail('An unavailable later item must reject the entire sale.');
        } catch (DomainException $error) {
            self::assertStringContainsString(
                $failure === 'missing' ? 'tidak ditemukan' : 'tidak mencukupi',
                $error->getMessage(),
            );
        }

        self::assertSame(8, $first->fresh()->stock);
        if ($failure === 'insufficient') {
            self::assertSame(1, $second->fresh()->stock);
        }
        self::assertFalse(DB::table('pesanan')->where('order_number', $orderNumber)->exists());
        self::assertSame(0, DB::connection()->transactionLevel());
    }

    public function test_restore_stock_and_idempotency_stamp_roll_back_together_and_allow_retry(): void
    {
        $first = $this->product(5);
        $second = $this->product(4);
        $order = $this->order([
            ['id' => $first->product_id, 'name' => $first->product_name, 'price' => 12500, 'qty' => 2],
            ['id' => $second->product_id, 'name' => $second->product_name, 'price' => 12500, 'qty' => 3],
        ]);
        Produk::reduceStockForOrder($order);
        $failure = new RuntimeException('Abort the enclosing cancellation.');

        try {
            DB::transaction(function () use ($order, $failure): void {
                Produk::restoreStockForOrder($order);
                self::assertNotNull($order->fresh()->stock_restored_at);
                throw $failure;
            });
            self::fail('The enclosing cancellation must abort.');
        } catch (RuntimeException $error) {
            self::assertSame($failure, $error);
        }

        self::assertSame(3, $first->fresh()->stock);
        self::assertSame(1, $second->fresh()->stock);
        self::assertNull($order->fresh()->stock_restored_at);
        self::assertSame(0, DB::connection()->transactionLevel());

        Produk::restoreStockForOrder($order->fresh());
        self::assertSame(5, $first->fresh()->stock);
        self::assertSame(4, $second->fresh()->stock);
        self::assertSame('2026-11-30 12:00:00', $order->fresh()->stock_restored_at->format('Y-m-d H:i:s'));
    }
}
