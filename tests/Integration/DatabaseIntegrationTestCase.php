<?php

namespace Tests\Integration;

use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Tests\Integration\Support\IntegrationEnvironment;
use Tests\Integration\Support\StockWorker;
use Throwable;

abstract class DatabaseIntegrationTestCase extends TestCase
{
    private static bool $schemaReady = false;

    private static ?PDO $suiteLockConnection = null;

    private array $productIds = [];

    private array $orderIds = [];

    private array $categoryIds = [];

    private array $userIds = [];

    private static function acquireSuiteLock(): void
    {
        if (self::$suiteLockConnection !== null) {
            return;
        }

        // Keep the advisory lock independent of Laravel's per-test disconnects.
        $config = DB::connection()->getConfig();
        $lockName = 'stock-integration-'.substr(hash('sha256', $config['database']), 0, 40);
        try {
            $connection = new PDO(
                'mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['database'].';charset=utf8mb4',
                $config['username'],
                $config['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3, PDO::ATTR_PERSISTENT => false],
            );
            if ($connection->query('SELECT DATABASE()')->fetchColumn() !== $config['database']) {
                throw new RuntimeException('The suite lock connection selected an unexpected database.');
            }
            $statement = $connection->prepare('SELECT GET_LOCK(?, 0)');
            $statement->execute([$lockName]);
            $acquired = (int) $statement->fetchColumn() === 1;
        } catch (Throwable) {
            // Do not expose connection credentials from a PDO exception.
            throw new RuntimeException('Cannot establish the dedicated integration suite lock connection.');
        }
        if (!$acquired) {
            throw new RuntimeException('Another database integration runner owns this _testing database. Run this lane serially.');
        }

        self::$suiteLockConnection = $connection;
        register_shutdown_function(static function () use ($lockName): void {
            try {
                $statement = self::$suiteLockConnection?->prepare('SELECT RELEASE_LOCK(?)');
                $statement?->execute([$lockName]);
            } catch (Throwable) {
                // A closed server session has already released its advisory lock.
            } finally {
                self::$suiteLockConnection = null;
            }
        });
    }

    public function createApplication()
    {
        $this->traitsUsedByTest = class_uses_recursive(static::class);

        return IntegrationEnvironment::application();
    }

    protected function setUp(): void
    {
        parent::setUp();
        IntegrationEnvironment::assertSafeConnection(DB::connection());
        self::acquireSuiteLock();

        if (!self::$schemaReady) {
            // The guarded connection is the only configured connection. No app DB can be migrated.
            $exitCode = $this->artisan('migrate:fresh', ['--database' => 'integration', '--force' => true])->run();
            self::assertSame(0, $exitCode, 'Dedicated integration database migrations failed.');
            self::$schemaReady = true;
        }

        foreach (DB::select('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?, ?, ?)', ['produks', 'pesanans', 'kategoris', 'users']) as $table) {
            self::assertSame('InnoDB', $table->ENGINE, $table->TABLE_NAME.' must use transactional InnoDB row locks.');
        }
        $this->travelTo('2026-11-30 12:00:00');
    }

    protected function tearDown(): void
    {
        try {
            if ($this->app !== null) {
                $connection = DB::connection();
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
                DB::table('pesanans')->whereIn('id', $this->orderIds)->delete();
                DB::table('produks')->whereIn('id_produk', $this->productIds)->delete();
                DB::table('kategoris')->whereIn('id_kategori', $this->categoryIds)->delete();
                DB::table('users')->whereIn('user_id', $this->userIds)->delete();
                DB::disconnect('integration_observer');
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function product(int $stock, array $attributes = []): Produk
    {
        $product = Produk::create(array_replace([
            'nama_produk' => 'Integration cake',
            'jenis_produk' => 'showcase',
            'harga' => 12500,
            'status_produk' => (string) $stock,
            'tanggal_expired' => null,
        ], $attributes));
        $this->productIds[] = $product->id_produk;

        return $product;
    }

    protected function order(array $items, string $number = 'DB-INTEGRATION-ORDER', array $attributes = []): Pesanan
    {
        $order = Pesanan::create(array_replace([
            'order_number' => $number,
            'customer_name' => 'Integration buyer',
            'email_pembeli' => 'integration@example.test',
            'jenis_penjualan' => 'Online',
            'payment_method' => 'COD',
            'shipping_method' => 'Pickup',
            'alamat_pengiriman' => 'Integration address snapshot',
            'payment_status' => 'Pending',
            'order_status' => 'Menunggu Konfirmasi',
            'total' => 12500,
            'shipping_cost' => 0,
        ], $attributes));
        $this->orderIds[] = $order->id;
        $order->storeItemSnapshots($items);

        return $order;
    }

    protected function category(): int
    {
        $id = DB::table('kategoris')->insertGetId([
            'nama_kategori' => 'Integration category',
            'gambar_kategori' => 'integration/category.jpg',
        ], 'id_kategori');
        $this->categoryIds[] = $id;

        return $id;
    }

    protected function buyer(): int
    {
        $id = DB::table('users')->insertGetId([
            'nama' => 'Integration buyer',
            'email' => 'integration-buyer@example.test',
            'no_hp' => '081234567890',
            'password' => 'not-used-for-authentication',
            'role' => 'pelanggan',
        ], 'user_id');
        $this->userIds[] = $id;

        return $id;
    }

    protected function assertDatabaseFailure(callable $operation, string $sqlState, int $driverCode): void
    {
        try {
            $operation();
        } catch (QueryException $error) {
            self::assertSame($sqlState, $error->errorInfo[0]);
            self::assertSame($driverCode, (int) $error->errorInfo[1]);

            return;
        }
        self::fail('The target engine accepted a write that must fail its database constraint.');
    }

    protected function awaitRowLock(StockWorker $worker, string $table): void
    {
        $this->awaitConnectionRowLock($worker->connectionId(), $table);
    }

    protected function awaitConnectionRowLock(int $connectionId, string $table): void
    {
        $observer = $this->observer();
        $holderId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        $deadline = hrtime(true) + 2_000_000_000;
        do {
            $waiting = $observer->selectOne(
                'SELECT locks.OBJECT_NAME FROM performance_schema.data_lock_waits AS waits '
                .'JOIN performance_schema.threads AS requester ON requester.THREAD_ID = waits.REQUESTING_THREAD_ID '
                .'JOIN performance_schema.threads AS blocker ON blocker.THREAD_ID = waits.BLOCKING_THREAD_ID '
                .'JOIN performance_schema.data_locks AS locks ON locks.ENGINE = waits.ENGINE AND locks.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID '
                .'WHERE requester.PROCESSLIST_ID = ? AND blocker.PROCESSLIST_ID = ? AND locks.OBJECT_SCHEMA = ? AND locks.OBJECT_NAME = ? LIMIT 1',
                [$connectionId, $holderId, DB::connection()->getDatabaseName(), $table],
            );
            if ($waiting !== null) {
                self::assertSame($table, $waiting->OBJECT_NAME);

                return;
            }
            usleep(1_000);
        } while (hrtime(true) < $deadline);

        self::fail('The competing operation did not enter an observed '.$table.' row-lock wait within two seconds.');
    }

    private function observer(): Connection
    {
        config(['database.connections.integration_observer' => DB::connection()->getConfig()]);
        $connection = DB::connection('integration_observer');
        IntegrationEnvironment::assertSafeConnection($connection);

        return $connection;
    }
}
