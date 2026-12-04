<?php

namespace Tests\Feature\Operations;

use App\Models\PesanKontak;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminContactMessageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
    }

    public function test_admin_can_access_contact_messages_page_with_stat_cards(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        PesanKontak::create([
            'name' => 'Siti Rahma',
            'email' => 'siti@example.com',
            'subject' => 'Tanya Pengiriman Luar Kota',
            'message' => 'Apakah melayani pengiriman ke luar kota?',
            'status' => 'Belum Dibaca',
        ]);

        PesanKontak::create([
            'name' => 'Budi Pratama',
            'email' => 'budi@example.com',
            'subject' => 'Custom Cake Order',
            'message' => 'Ingin message custom kue 3 tingkat.',
            'status' => 'Dibaca',
        ]);

        PesanKontak::create([
            'name' => 'Andi Wijaya',
            'email' => 'andi@example.com',
            'subject' => 'Konfirmasi Pembayaran',
            'message' => 'Sudah bayar via transfer.',
            'status' => 'Dibalas',
        ]);

        $response = $this->actingAs($admin)->get(route('messages.index'));

        $response->assertStatus(200);
        $response->assertSee('Pesan Kontak Pelanggan');

        // Assert presence of redesigned stat-cards

        // Assert metric titles and counts
        $response->assertSee('Total Pesan Masuk');
        $response->assertSee('Belum Dibaca');
        $response->assertSee('Sudah Dibalas');
        $response->assertSee('Sudah Dibaca (1)');

        // Assert message details in table
        $response->assertSee('Siti Rahma');
        $response->assertSee('Budi Pratama');
        $response->assertSee('Andi Wijaya');
    }

    public function test_admin_can_filter_contact_messages_by_status(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $msg1 = PesanKontak::create([
            'name' => 'Siti Rahma',
            'email' => 'siti@example.com',
            'subject' => 'Tanya Pengiriman',
            'message' => 'Pesan 1',
            'status' => 'Belum Dibaca',
        ]);

        $msg2 = PesanKontak::create([
            'name' => 'Budi Pratama',
            'email' => 'budi@example.com',
            'subject' => 'Custom Order',
            'message' => 'Pesan 2',
            'status' => 'Dibalas',
        ]);

        // Filter: Belum Dibaca
        $response = $this->actingAs($admin)->get(route('messages.index', ['status' => 'Belum Dibaca']));
        $response->assertStatus(200);
        $response->assertSee($msg1->name);
        $this->assertSame([$msg1->id], $response->viewData('messages')->modelKeys());

        // Filter: Dibalas
        $responseDibalas = $this->actingAs($admin)->get(route('messages.index', ['status' => 'Dibalas']));
        $responseDibalas->assertStatus(200);
        $responseDibalas->assertSee($msg2->name);
        $this->assertSame([$msg2->id], $responseDibalas->viewData('messages')->modelKeys());
    }

    public function test_admin_can_update_message_status(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $msg = PesanKontak::create([
            'name' => 'Rina Melati',
            'email' => 'rina@example.com',
            'subject' => 'Konsultasi Menu',
            'message' => 'Apakah ada menu gluten free?',
            'status' => 'Belum Dibaca',
        ]);

        $response = $this->actingAs($admin)->patch(route('messages.update-status', $msg->id), [
            'status' => 'Dibalas',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('pesan_kontak', [
            'id' => $msg->id,
            'status' => 'Dibalas',
        ]);
    }

    public function test_admin_can_delete_message(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $msg = PesanKontak::create([
            'name' => 'Doni Siregar',
            'email' => 'doni@example.com',
            'subject' => 'Spam Message',
            'message' => 'Penawaran promosi eksternal.',
            'status' => 'Belum Dibaca',
        ]);

        $response = $this->actingAs($admin)->delete(route('messages.destroy', $msg->id));

        $response->assertRedirect();
        $this->assertDatabaseMissing('pesan_kontak', [
            'id' => $msg->id,
        ]);
    }

    public function test_admin_can_bulk_delete_messages(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $msg1 = PesanKontak::create([
            'name' => 'Pengguna 1',
            'email' => 'user1@example.com',
            'subject' => 'Subjek 1',
            'message' => 'Pesan 1',
            'status' => 'Belum Dibaca',
        ]);

        $msg2 = PesanKontak::create([
            'name' => 'Pengguna 2',
            'email' => 'user2@example.com',
            'subject' => 'Subjek 2',
            'message' => 'Pesan 2',
            'status' => 'Dibaca',
        ]);

        $response = $this->actingAs($admin)->post(route('messages.bulk-delete'), [
            'ids' => "{$msg1->id},{$msg2->id}",
        ]);

        $response->assertRedirect();
        $this->assertDatabaseMissing('pesan_kontak', ['id' => $msg1->id]);
        $this->assertDatabaseMissing('pesan_kontak', ['id' => $msg2->id]);
    }

    public function test_reading_message_marks_unread_but_never_regresses_replied_status(): void
    {
        $staff = $this->createStaff(['role' => 'kasir']);
        foreach (['Belum Dibaca' => 'Dibaca', 'Dibalas' => 'Dibalas'] as $before => $after) {
            $message = PesanKontak::create(['name' => 'Reader', 'email' => 'reader@example.test', 'subject' => 'Question', 'message' => 'Message body', 'status' => $before]);
            $this->actingAs($staff)->getJson(route('messages.show', $message->id))->assertOk()->assertJsonPath('data.status', $after)->assertJsonPath('data.pesan', 'Message body');
            $this->assertSame($after, $message->fresh()->status);
        }
    }

    public function test_cashier_cannot_delete_messages_individually_or_in_bulk(): void
    {
        $message = PesanKontak::create(['name' => 'Protected', 'email' => 'protected@example.test', 'subject' => 'Question', 'message' => 'Keep me', 'status' => 'Dibalas']);
        $this->actingAs($this->createStaff(['role' => 'kasir']))->deleteJson(route('messages.destroy', $message->id))->assertForbidden();
        $this->postJson(route('messages.bulk-delete'), ['ids' => [$message->id]])->assertForbidden();
        $this->assertDatabaseHas('pesan_kontak', ['id' => $message->id, 'status' => 'Dibalas']);
    }

    public function test_invalid_status_leaves_message_unchanged(): void
    {
        $message = PesanKontak::create(['name' => 'Protected', 'email' => 'protected@example.test', 'subject' => 'Question', 'message' => 'Keep me', 'status' => 'Dibalas']);
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))->patchJson(route('messages.update-status', $message->id), ['status' => 'Deleted'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('Dibalas', $message->fresh()->status);
    }
}
