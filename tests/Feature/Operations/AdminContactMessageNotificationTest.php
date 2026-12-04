<?php

namespace Tests\Feature\Operations;

use App\Mail\SuratPesanKontakBaruAdmin;
use App\Models\PesanKontak;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminContactMessageNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_message_submission_triggers_admin_email_notification(): void
    {
        Mail::fake();

        $admin = Pengguna::factory()->create([
            'role' => 'admin',
            'email' => 'admin_test@zyhcorner.com',
        ]);

        $response = $this->post(route('contact.send'), [
            'nama' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'subjek' => 'Pertanyaan Pemesanan Kue Ultah',
            'pesan' => 'Halo, apakah bisa pesan kue ultah tema luar angkasa?',
        ]);

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pesan_kontak', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'subject' => 'Pertanyaan Pemesanan Kue Ultah',
            'status' => 'Belum Dibaca',
        ]);

        Mail::assertSent(SuratPesanKontakBaruAdmin::class, function ($mail) use ($admin) {
            return $mail->hasTo($admin->email) &&
                   $mail->messageData->email === 'budi@example.com';
        });
    }

    public function test_contact_message_ajax_submission_triggers_admin_email_notification(): void
    {
        Mail::fake();

        Pengguna::factory()->create([
            'role' => 'admin',
            'email' => 'admin_ajax@zyhcorner.com',
        ]);

        $response = $this->postJson(route('contact.send'), [
            'nama' => 'Siti Nurhaliza',
            'email' => 'siti@example.com',
            'subjek' => 'Kerjasama Catering Acara',
            'pesan' => 'Kami ingin memesan paket snack box 100 pcs untuk kantor.',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseHas('pesan_kontak', [
            'name' => 'Siti Nurhaliza',
            'email' => 'siti@example.com',
        ]);

        Mail::assertSent(SuratPesanKontakBaruAdmin::class, function ($mail) {
            return $mail->messageData->email === 'siti@example.com' &&
                   $mail->messageData->subject === 'Kerjasama Catering Acara';
        });
    }

    public function test_mailable_renders_expected_content_and_subject(): void
    {
        $message = PesanKontak::create([
            'name' => 'Dewi Lestari',
            'email' => 'dewi@example.com',
            'subject' => 'Kue Kering Lebaran',
            'message' => 'Apakah ada paket hampers kue kering untuk lebaran?',
            'status' => 'Belum Dibaca',
        ]);

        $mailable = new SuratPesanKontakBaruAdmin($message);
        $mailable->build();

        $this->assertEquals('[Zyh Corner] Pesan Kontak Baru: Kue Kering Lebaran', $mailable->subject);

        $viewData = $mailable->buildViewData();
        $html = view($mailable->view, $viewData)->render();

        $this->assertStringContainsString('Dewi Lestari', $html);
        $this->assertStringContainsString('dewi@example.com', $html);
        $this->assertStringContainsString('Kue Kering Lebaran', $html);
        $this->assertStringContainsString('Apakah ada paket hampers kue kering untuk lebaran?', $html);
        $this->assertStringContainsString(url('admin/messages'), $html);
    }

    public function test_invalid_contact_submission_sends_no_mail_and_persists_nothing(): void
    {
        Mail::fake();
        $this->postJson(route('contact.send'), ['nama' => '', 'email' => 'invalid', 'subjek' => '', 'pesan' => ''])->assertUnprocessable()->assertJsonValidationErrors(['nama', 'email', 'subjek', 'pesan']);
        $this->assertDatabaseCount('pesan_kontak', 0);
        Mail::assertNothingSent();
    }

    public function test_transport_failure_does_not_discard_contact_message(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Transport unavailable'));
        $this->postJson(route('contact.send'), ['nama' => 'Sender', 'email' => 'sender@example.test', 'subjek' => 'Delivery question', 'pesan' => 'Please confirm delivery availability.'])->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('pesan_kontak', ['email' => 'sender@example.test', 'status' => 'Belum Dibaca']);
    }
}
