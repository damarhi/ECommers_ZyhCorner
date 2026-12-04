<?php

declare(strict_types=1);

use App\Models\Kasir;
use App\Models\Pelanggan;
use App\Models\Kategori;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\Pengguna;
use App\Models\AlamatPengguna;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

$app = require __DIR__ . '/bootstrap.php';
$database = config('database.connections.sqlite.database');
if (is_link($database)) {
    throw new RuntimeException('Refusing a symlink database.');
}
if (!is_file($database)) {
    touch($database);
}
if (!Schema::hasTable('migrations')) {
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
}
// One browser worker, one reset before every test; never an HTTP test-only route.
Schema::disableForeignKeyConstraints();
try {
    foreach (Schema::getTableListing() as $table) {
        if ($table !== 'migrations' && !str_starts_with($table, 'sqlite_')) {
            DB::table($table)->delete();
        }
    }
} finally {
    Schema::enableForeignKeyConstraints();
}
$app['cache']->flush();
foreach (glob(storage_path('framework/sessions/*')) ?: [] as $session) {
    if (is_file($session)) {
        unlink($session);
    }
}
$password = Hash::make('Browser-test-only-2026!');
foreach ([['admin', 1], ['kasir', 2], ['customer', 3], ['blocked', 4], ['inactive', 5]] as [$name, $id]) {
    $role = in_array($name, ['customer', 'blocked'], true) ? 'pelanggan' : ($name === 'inactive' ? 'kasir' : $name);
    $user = new Pengguna();
    $user->forceFill(['user_id' => $id, 'name' => 'Browser ' . ucfirst($name), 'email' => $name . '@example.test', 'phone_number' => '08123456000' . $id, 'password' => $password, 'role' => $role, 'address' => 'Jalan Browser Rumah 1'])->save();
    if ($role === 'kasir') {
        Kasir::create(['user_id' => $user->user_id, 'name' => $user->name, 'email' => $user->email, 'status' => $name === 'inactive' ? 'Deactive' : 'Active']);
    } elseif ($role === 'pelanggan') {
        Pelanggan::create(['user_id' => $id, 'name' => $user->name, 'contact' => $user->phone_number, 'status' => $name === 'blocked' ? 'Blocked' : 'Active']);
    }
}
$image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', true);
file_put_contents(storage_path('app/public/browser.png'), $image);
$category = new Kategori();
$category->forceFill(['category_id' => 1, 'category_name' => 'Browser Cakes', 'category_image' => 'browser.png'])->save();
$xss = '</script><script>alert("browser-xss")</script>';
foreach ([
    [1, 'Browser Chocolate Cake', 'showcase', 25000, '12'],
    [2, 'Browser Vanilla Cake', 'showcase', 18000, '8'],
    [3, 'Browser Sold Out Cake', 'showcase', 19000, '0'],
    [4, 'Browser Custom Cake', 'kustom', 90000, '3'],
    [5, 'Browser ' . $xss, 'showcase', 30000, '4'],
] as [$id, $name, $type, $price, $stock]) {
    $product = new Produk();
    $product->forceFill(['product_id' => $id, 'category_id' => 1, 'product_name' => $name, 'product_type' => $type, 'price' => $price, 'product_status' => $stock, 'description' => 'Fresh browser fixture ' . $name, 'expiry_date' => now()->addDays(30)->toDateString(), 'photo_1' => 'browser.png', 'allows_custom_text' => $id === 1])->save();
}
foreach ([['Rumah Browser', 'Browser Home Recipient', 'Jalan Browser Rumah 1', true], ['Kantor Browser', 'Browser Office Recipient', 'Jalan Browser Kantor 2', false]] as $index => [$label, $recipient, $street, $default]) {
    $address = new AlamatPengguna();
    $address->forceFill(['id' => $index + 1, 'user_id' => 3, 'label' => $label, 'recipient_name' => $recipient, 'recipient_phone' => '081234560003', 'destination_area_id' => 'browser-area-home', 'destination_area_name' => 'Browser Kerinci, Pelalawan, Riau', 'postal_code' => '28654', 'street_address' => $street, 'is_default' => $default])->save();
}
// Existing lifecycle states are fixtures; browser actions perform every mutation under test.
foreach ([[101, 'menunggu pembayaran', 'Unpaid', 'BANK TRANSFER'], [102, 'selesai', 'Paid', 'COD'], [103, 'menunggu konfirmasi', 'Pending', 'BANK TRANSFER'], [104, 'dikemas', 'Paid', 'BANK TRANSFER'], [105, 'dikirim', 'Paid', 'BANK TRANSFER']] as [$id, $status, $payment, $method]) {
    $order = new Pesanan();
    $order->forceFill([
        'id' => $id, 'order_number' => 'BROWSER-' . $id, 'user_id' => 3,
        'customer_name' => 'Browser Pelanggan', 'buyer_email' => 'customer@example.test',
        'sales_type' => 'Online', 'payment_method' => $method,
        'shipping_method' => 'Pick Up', 'shipping_address' => 'Jalan Browser Rumah 1',
        'order_status' => $status, 'payment_status' => $payment, 'total' => 25000,
    ])->save();
    $order->storeItemSnapshots([['id' => 1, 'name' => 'Browser Chocolate Cake', 'price' => 25000, 'qty' => 1, 'image' => $id === 102 ? 'http://localhost/storage/browser.png' : 'browser.png']]);
    if ($id === 103) {
        file_put_contents(storage_path('app/public/browser-proof-103.png'), $image);
        $order->forceFill([
            'payment_proof' => 'browser-proof-103.png',
            'payment_proof_uploaded_at' => now(),
        ])->save();
    }
}
echo "Browser fixtures ready in isolated SQLite.\n";
