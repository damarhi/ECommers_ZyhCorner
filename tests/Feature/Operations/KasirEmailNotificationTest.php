<?php

namespace Tests\Feature\Operations;

use App\Mail\SuratPesananBaruKasir;
use App\Mail\SuratProdukKadaluarsaKasir;
use App\Mail\SuratReturProdukKasir;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\ProdukKedaluwarsa;
use App\Models\Retur;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class KasirEmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pesanan_baru_triggers_kasir_email_notification()
    {
        Mail::fake();
        config(['services.notifications.kasir_email' => 'qwertyuiopxaw@gmail.com']);

        $kasir = $this->createStaff([
            'name' => 'Kasir Zyh',
            'email' => 'kasir@zyhcorner.com',
            'phone_number' => '08123456789',
            'password' => bcrypt('password'),
            'role' => 'kasir',
        ]);

        $kategori = \App\Models\Kategori::create([
            'category_name' => 'Kue Karamel Cat',
            'category_image' => 'dummy.png',
        ]);

        $product = Produk::create([
            'category_id' => $kategori->category_id,
            'product_name' => 'Kue Karamel',
            'price' => 50000,
            'product_status' => '10',
            'product_type' => 'showcase',
        ]);

        $pelanggan = Pengguna::factory()->create([
            'name' => 'Pelanggan Zyh',
            'email' => 'pembeli@zyhcorner.com',
            'phone_number' => '08123456799',
            'password' => bcrypt('password'),
            'role' => 'pelanggan',
        ]);

        $response = $this->actingAs($pelanggan)->postJson('/checkout', [
            'items' => [
                ['id' => $product->product_id, 'qty' => 1]
            ],
            'payment_method' => 'COD',
            'address' => 'Jl. Test No. 123',
        ]);

        $response->assertStatus(200);

        Mail::assertSent(SuratPesananBaruKasir::class, function ($mail) {
            return $mail->hasTo('qwertyuiopxaw@gmail.com') && $mail->hasTo('kasir@zyhcorner.com');
        });
    }

    public function test_retur_produk_triggers_kasir_email_notification()
    {
        Mail::fake();
        config(['services.notifications.kasir_email' => 'qwertyuiopxaw@gmail.com']);
        \Illuminate\Support\Facades\Storage::fake('public');

        $user = Pengguna::create([
            'name' => 'Pelanggan Test',
            'email' => 'pelanggan@gmail.com',
            'phone_number' => '08123456780',
            'password' => bcrypt('password'),
            'role' => 'pelanggan',
        ]);

        $order = Pesanan::create([
            'order_number' => '#TEST12',
            'sales_type' => 'Online',
            'payment_method' => 'COD',
            'customer_name' => 'Pelanggan Test',
            'buyer_email' => 'pelanggan@gmail.com',
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'total' => 50000,
        ]);

        $file = \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg');

        $response = $this->actingAs($user)->postJson("/order-history/{$order->id}/return", [
            'reason' => 'Barang Rusak',
            'description' => 'Kemasan pecah',
            'photo' => $file,
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('retur', [
            'customer_name' => 'Pelanggan Test',
            'order_id' => '#TEST12',
        ]);

        $retur = Retur::where('order_id', '#TEST12')->first();
        $this->assertNotNull($retur->return_photo);
        $this->assertStringContainsString('uploads/retur/', $retur->return_photo);

        Mail::assertSent(SuratReturProdukKasir::class, function ($mail) {
            return $mail->hasTo('qwertyuiopxaw@gmail.com');
        });

        // Test admin updating return status maintains foto_retur intact
        $admin = Pengguna::factory()->create([
            'name' => 'Admin Test',
            'email' => 'admin_test@gmail.com',
            'phone_number' => '081234567899',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $updateResponse = $this->actingAs($admin)->put(route('returs.update', $retur->id), [
            'customer_name' => $retur->customer_name,
            'order_id' => $retur->order_id,
            'reason' => $retur->reason,
            'product_name' => $retur->product_name,
            'return_date' => $retur->return_date,
            'status' => 'Accepted',
        ]);

        $updateResponse->assertRedirect(route('retur.index'));
        $retur->refresh();
        $this->assertEquals('Accepted', $retur->status);
        $this->assertNotNull($retur->return_photo);
        $this->assertStringContainsString('uploads/retur/', $retur->return_photo);
    }

    public function test_produk_kadaluarsa_triggers_kasir_email_notification()
    {
        Mail::fake();
        config(['services.notifications.kasir_email' => 'qwertyuiopxaw@gmail.com']);

        $product = Produk::create([
            'product_name' => 'Kue Expired Test',
            'price' => 30000,
            'stok' => 5,
            'product_status' => 'Tersedia',
            'product_type' => 'showcase',
            'expiry_date' => now()->subDay()->toDateString(),
        ]);

        Produk::checkAndEmptyExpiredProducts();

        Mail::assertSent(SuratProdukKadaluarsaKasir::class, function ($mail) {
            return $mail->hasTo('qwertyuiopxaw@gmail.com');
        });
    }
}
