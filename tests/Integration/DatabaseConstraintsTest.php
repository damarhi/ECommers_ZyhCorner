<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

final class DatabaseConstraintsTest extends DatabaseIntegrationTestCase
{
    public function test_suite_lock_survives_laravel_disconnects_and_rejects_a_competing_connection(): void
    {
        $lockName = 'stock-integration-'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 40);
        $ownerId = (int) DB::selectOne('SELECT IS_USED_LOCK(?) AS owner_id', [$lockName])->owner_id;
        $applicationId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        self::assertGreaterThan(0, $ownerId);
        self::assertNotSame($applicationId, $ownerId);

        // Laravel tears these connections down between tests; the suite lock must outlive them.
        DB::purge('integration');
        self::assertNotSame($applicationId, (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id);
        self::assertSame($ownerId, (int) DB::selectOne('SELECT IS_USED_LOCK(?) AS owner_id', [$lockName])->owner_id);
        config(['database.connections.integration_lock_contender' => DB::connection()->getConfig()]);
        $contender = DB::connection('integration_lock_contender');
        try {
            self::assertSame(0, (int) $contender->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lockName])->acquired);
        } finally {
            $contender->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lockName]);
            DB::purge('integration_lock_contender');
        }
    }

    public static function foreignKeyCases(): array
    {
        return [
            'product category' => ['produks', 'id_kategori', 'kategoris', 'id_kategori'],
            'discount product' => ['diskons', 'id_produk', 'produks', 'id_produk'],
            'expiry product' => ['produk_kadaluarsas', 'id_produk', 'produks', 'id_produk'],
            'order owner' => ['pesanans', 'user_id', 'users', 'user_id'],
            'return owner' => ['returs', 'user_id', 'users', 'user_id'],
            'customer account' => ['customers', 'user_id', 'users', 'user_id'],
            'address owner' => ['user_addresses', 'user_id', 'users', 'user_id'],
        ];
    }

    #[DataProvider('foreignKeyCases')]
    public function test_mysql_rejects_orphaned_foreign_keys_without_persisting_a_child(
        string $table,
        string $column,
        string $parent,
        string $primaryKey,
    ): void {
        DB::beginTransaction();
        $missingId = (int) DB::table($parent)->max($primaryKey) + 1;
        self::assertFalse(DB::table($parent)->where($primaryKey, $missingId)->exists());
        $before = DB::table($table)->count();
        $attributes = array_replace($this->childAttributes($table), [$column => $missingId]);

        $this->assertDatabaseFailure(
            static fn () => DB::table($table)->insert($attributes),
            '23000',
            1452,
        );

        self::assertSame($before, DB::table($table)->count());
        self::assertFalse(DB::table($table)->where($column, $missingId)->exists());
    }

    public function test_deleting_a_category_keeps_the_product_and_nulls_only_its_category(): void
    {
        DB::beginTransaction();
        $categoryId = $this->category();
        $product = $this->product(9, ['id_kategori' => $categoryId]);
        $before = DB::table('produks')->where('id_produk', $product->id_produk)->first();

        DB::table('kategoris')->where('id_kategori', $categoryId)->delete();

        self::assertFalse(DB::table('kategoris')->where('id_kategori', $categoryId)->exists());
        $after = DB::table('produks')->where('id_produk', $product->id_produk)->first();
        self::assertNotNull($after);
        $expected = (array) $before;
        $expected['id_kategori'] = null;
        self::assertSame($expected, (array) $after);
    }

    public function test_deleting_a_product_cascades_discount_and_expiry_rows_but_preserves_order_snapshots(): void
    {
        DB::beginTransaction();
        $product = $this->product(6);
        $snapshot = [['id' => $product->id_produk, 'name' => 'Historical cake', 'price' => 12500, 'qty' => 2]];
        $order = $this->order($snapshot);
        $expected = $order->detailPesanan()->sole()->snapshot();
        self::assertEquals($product->id_produk, $expected['id']);
        $expected['id'] = $expected['id_produk'] = null;
        $orderBefore = (array) DB::table('pesanans')->where('id', $order->id)->first();
        $discountId = DB::table('diskons')->insertGetId(array_replace(
            $this->childAttributes('diskons'),
            ['id_produk' => $product->id_produk],
        ), 'id_diskon');
        $expiryId = DB::table('produk_kadaluarsas')->insertGetId(array_replace(
            $this->childAttributes('produk_kadaluarsas'),
            ['id_produk' => $product->id_produk],
        ), 'id_expired');
        self::assertTrue(DB::table('diskons')->where('id_diskon', $discountId)->exists());
        self::assertTrue(DB::table('produk_kadaluarsas')->where('id_expired', $expiryId)->exists());

        DB::table('produks')->where('id_produk', $product->id_produk)->delete();

        self::assertFalse(DB::table('diskons')->where('id_diskon', $discountId)->exists());
        self::assertFalse(DB::table('produk_kadaluarsas')->where('id_expired', $expiryId)->exists());
        self::assertSame([$expected], $order->fresh()->itemSnapshots());
        self::assertSame($orderBefore, (array) DB::table('pesanans')->where('id', $order->id)->first());

        DB::table('pesanans')->where('id', $order->id)->delete();
        $this->assertDatabaseMissing('detail_pesanan', ['pesanan_id' => $order->id]);
    }

    public function test_deleting_an_account_cascades_addresses_but_preserves_order_customer_and_return_history(): void
    {
        DB::beginTransaction();
        $userId = $this->buyer();
        $order = $this->order([], attributes: ['user_id' => $userId]);
        $customerId = DB::table('customers')->insertGetId(array_replace(
            $this->childAttributes('customers'),
            ['user_id' => $userId],
        ));
        $returnId = DB::table('returs')->insertGetId(array_replace(
            $this->childAttributes('returs'),
            ['user_id' => $userId, 'order_id' => $order->order_number],
        ));
        $addressId = DB::table('user_addresses')->insertGetId(array_replace(
            $this->childAttributes('user_addresses'),
            ['user_id' => $userId],
        ));
        $orderBefore = (array) DB::table('pesanans')->where('id', $order->id)->first();
        $customerBefore = (array) DB::table('customers')->where('id', $customerId)->first();
        $returnBefore = (array) DB::table('returs')->where('id', $returnId)->first();
        self::assertTrue(DB::table('user_addresses')->where('id', $addressId)->exists());

        DB::table('users')->where('user_id', $userId)->delete();

        self::assertFalse(DB::table('users')->where('user_id', $userId)->exists());
        self::assertFalse(DB::table('user_addresses')->where('id', $addressId)->exists());
        foreach ([
            ['pesanans', $order->id, $orderBefore],
            ['customers', $customerId, $customerBefore],
            ['returs', $returnId, $returnBefore],
        ] as [$table, $id, $before]) {
            $after = DB::table($table)->where('id', $id)->first();
            self::assertNotNull($after, $table.' history must survive account deletion.');
            $before['user_id'] = null;
            self::assertSame($before, (array) $after);
        }
    }

    public function test_duplicate_order_number_rolls_back_earlier_stock_changes_in_the_transaction(): void
    {
        $product = $this->product(7);
        $order = $this->order([], 'DB-UNIQUE-ORDER');
        $before = (array) DB::table('pesanans')->where('id', $order->id)->first();

        $this->assertDatabaseFailure(function () use ($product, $order): void {
            DB::transaction(function () use ($product, $order): void {
                $product->reduceStock(2);
                $this->order([], $order->order_number);
            });
        }, '23000', 1062);

        self::assertSame(7, $product->fresh()->stok);
        self::assertSame(1, DB::table('pesanans')->where('order_number', $order->order_number)->count());
        self::assertSame($before, (array) DB::table('pesanans')->where('id', $order->id)->first());
        self::assertSame(0, DB::connection()->transactionLevel());
    }

    private function childAttributes(string $table): array
    {
        return match ($table) {
            'produks' => [
                'nama_produk' => 'Orphan cake',
                'harga' => 12500,
                'status_produk' => '3',
                'jenis_produk' => 'showcase',
            ],
            'diskons' => [
                'nama_diskon' => 'Integration discount',
                'tipe_diskon' => 'persen',
                'nilai_diskon' => 10,
            ],
            'produk_kadaluarsas' => ['tanggal_expired' => '2026-12-02'],
            'pesanans' => [
                'order_number' => 'DB-ORPHAN-ORDER',
                'customer_name' => 'Integration buyer',
                'payment_status' => 'Pending',
                'order_status' => 'Menunggu Konfirmasi',
                'total' => 12500,
            ],
            'returs' => [
                'customer_name' => 'Integration buyer',
                'order_id' => 'DB-RETURN-SNAPSHOT',
                'reason' => 'Integration return reason',
                'return_date' => '2026-11-30',
                'product_name' => 'Historical cake',
            ],
            'customers' => ['name' => 'Integration buyer', 'contact' => 'integration@example.test'],
            'user_addresses' => [
                'recipient_name' => 'Integration buyer',
                'recipient_phone' => '081234567890',
                'street_address' => 'Integration delivery address',
            ],
        };
    }
}
