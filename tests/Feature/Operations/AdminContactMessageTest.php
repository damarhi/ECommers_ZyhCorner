<?php

namespace Tests\Feature\Operations;

use App\Models\ContactMessage;
use App\Models\User;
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
        $admin = User::factory()->create(['role' => 'admin']);

        ContactMessage::create([
            'nama' => 'Siti Rahma',
            'email' => 'siti@example.com',
            'subjek' => 'Tanya Pengiriman Luar Kota',
            'pesan' => 'Apakah melayani pengiriman ke luar kota?',
            'status' => 'Belum Dibaca',
        ]);

        ContactMessage::create([
            'nama' => 'Budi Pratama',
            'email' => 'budi@example.com',
            'subjek' => 'Custom Cake Order',
            'pesan' => 'Ingin pesan custom kue 3 tingkat.',
            'status' => 'Dibaca',
        ]);

        ContactMessage::create([
            'nama' => 'Andi Wijaya',
            'email' => 'andi@example.com',
            'subjek' => 'Konfirmasi Pembayaran',
            'pesan' => 'Sudah bayar via transfer.',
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
        $admin = User::factory()->create(['role' => 'admin']);

        $msg1 = ContactMessage::create([
            'nama' => 'Siti Rahma',
            'email' => 'siti@example.com',
            'subjek' => 'Tanya Pengiriman',
            'pesan' => 'Pesan 1',
            'status' => 'Belum Dibaca',
        ]);

        $msg2 = ContactMessage::create([
            'nama' => 'Budi Pratama',
            'email' => 'budi@example.com',
            'subjek' => 'Custom Order',
            'pesan' => 'Pesan 2',
            'status' => 'Dibalas',
        ]);

        // Filter: Belum Dibaca
        $response = $this->actingAs($admin)->get(route('messages.index', ['status' => 'Belum Dibaca']));
        $response->assertStatus(200);
        $response->assertSee($msg1->nama);
        $this->assertSame([$msg1->id], $response->viewData('messages')->modelKeys());

        // Filter: Dibalas
        $responseDibalas = $this->actingAs($admin)->get(route('messages.index', ['status' => 'Dibalas']));
        $responseDibalas->assertStatus(200);
        $responseDibalas->assertSee($msg2->nama);
        $this->assertSame([$msg2->id], $responseDibalas->viewData('messages')->modelKeys());
    }

    public function test_admin_can_update_message_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $msg = ContactMessage::create([
            'nama' => 'Rina Melati',
            'email' => 'rina@example.com',
            'subjek' => 'Konsultasi Menu',
            'pesan' => 'Apakah ada menu gluten free?',
            'status' => 'Belum Dibaca',
        ]);

        $response = $this->actingAs($admin)->patch(route('messages.update-status', $msg->id), [
            'status' => 'Dibalas',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('contact_messages', [
            'id' => $msg->id,
            'status' => 'Dibalas',
        ]);
    }

    public function test_admin_can_delete_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $msg = ContactMessage::create([
            'nama' => 'Doni Siregar',
            'email' => 'doni@example.com',
            'subjek' => 'Spam Message',
            'pesan' => 'Penawaran promosi eksternal.',
            'status' => 'Belum Dibaca',
        ]);

        $response = $this->actingAs($admin)->delete(route('messages.destroy', $msg->id));

        $response->assertRedirect();
        $this->assertDatabaseMissing('contact_messages', [
            'id' => $msg->id,
        ]);
    }

    public function test_admin_can_bulk_delete_messages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $msg1 = ContactMessage::create([
            'nama' => 'User 1',
            'email' => 'user1@example.com',
            'subjek' => 'Subjek 1',
            'pesan' => 'Pesan 1',
            'status' => 'Belum Dibaca',
        ]);

        $msg2 = ContactMessage::create([
            'nama' => 'User 2',
            'email' => 'user2@example.com',
            'subjek' => 'Subjek 2',
            'pesan' => 'Pesan 2',
            'status' => 'Dibaca',
        ]);

        $response = $this->actingAs($admin)->post(route('messages.bulk-delete'), [
            'ids' => "{$msg1->id},{$msg2->id}",
        ]);

        $response->assertRedirect();
        $this->assertDatabaseMissing('contact_messages', ['id' => $msg1->id]);
        $this->assertDatabaseMissing('contact_messages', ['id' => $msg2->id]);
    }

    public function test_reading_message_marks_unread_but_never_regresses_replied_status(): void
    {
        $staff = User::factory()->create(['role' => 'kasir']);
        foreach (['Belum Dibaca' => 'Dibaca', 'Dibalas' => 'Dibalas'] as $before => $after) {
            $message = ContactMessage::create(['nama' => 'Reader', 'email' => 'reader@example.test', 'subjek' => 'Question', 'pesan' => 'Message body', 'status' => $before]);
            $this->actingAs($staff)->getJson(route('messages.show', $message->id))->assertOk()->assertJsonPath('data.status', $after)->assertJsonPath('data.pesan', 'Message body');
            $this->assertSame($after, $message->fresh()->status);
        }
    }

    public function test_cashier_cannot_delete_messages_individually_or_in_bulk(): void
    {
        $message = ContactMessage::create(['nama' => 'Protected', 'email' => 'protected@example.test', 'subjek' => 'Question', 'pesan' => 'Keep me', 'status' => 'Dibalas']);
        $this->actingAs(User::factory()->create(['role' => 'kasir']))->deleteJson(route('messages.destroy', $message->id))->assertForbidden();
        $this->postJson(route('messages.bulk-delete'), ['ids' => [$message->id]])->assertForbidden();
        $this->assertDatabaseHas('contact_messages', ['id' => $message->id, 'status' => 'Dibalas']);
    }

    public function test_invalid_status_leaves_message_unchanged(): void
    {
        $message = ContactMessage::create(['nama' => 'Protected', 'email' => 'protected@example.test', 'subjek' => 'Question', 'pesan' => 'Keep me', 'status' => 'Dibalas']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->patchJson(route('messages.update-status', $message->id), ['status' => 'Deleted'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('Dibalas', $message->fresh()->status);
    }
}
