<?php

namespace Tests\Feature\Identity;

use App\Models\VerifikasiOtp;
use App\Models\Pengguna;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class RegistrationTest extends IdentityTestCase
{
    private function payload(array $changes = []): array
    {
        return array_replace(['name' => 'Budi Santoso', 'email' => 'budi@example.com', 'phone_number' => '081234567891', 'password' => 'secret123', 'password_confirmation' => 'secret123'], $changes);
    }

    public function test_registration_sends_real_otp_payload_without_creating_account_or_storing_plaintext_password(): void
    {
        config(['services.brevo.api_key' => 'test-brevo-key']);
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => 'test-message'], 201)]);
        $this->post(route('register.post'), $this->payload(['role' => 'admin', 'google_id' => 'injected']))
            ->assertRedirect(route('register.verify'));
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertGuest();
        $pending = session('register_pending');
        $this->assertSame('budi@example.com', $pending['email']);
        $this->assertSame('Budi Santoso', $pending['name']);
        $this->assertArrayNotHasKey('password', $pending);
        $this->assertTrue(Hash::check('secret123', $pending['password_hash']));
        $otp = VerifikasiOtp::findOrFail('budi@example.com');
        $this->assertSame(0, $otp->attempts);
        $this->assertTrue($otp->expires_at->equalTo(now()->addMinutes(5)));
        Http::assertSent(fn ($request) => $request->url() === 'https://api.brevo.com/v3/smtp/email'
            && $request->hasHeader('api-key', 'test-brevo-key')
            && $request['to'][0]['email'] === 'budi@example.com'
            && str_contains($request['htmlContent'], (string) $otp->otp_code));
        $this->post(route('register.verify.post'), ['otp' => (string) $otp->otp_code])->assertRedirect('/');
        $user = Pengguna::where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame('pelanggan', $user->role);
        $this->assertNull($user->google_id);
        $this->assertTrue(Hash::check('secret123', $user->password));
    }

    public static function invalidRegistration(): array
    {
        return [
            'required' => [['name' => null, 'email' => null, 'phone_number' => null, 'password' => null], ['name', 'email', 'phone_number', 'password']],
            'name type' => [['name' => ['bad']], ['name']],
            'name max plus one' => [['name' => str_repeat('a', 256)], ['name']],
            'email invalid' => [['email' => 'not-email'], ['email']],
            'phone nonnumeric' => [['phone_number' => 'phone'], ['phone_number']],
            'password below minimum' => [['password' => '12345', 'password_confirmation' => '12345'], ['password']],
            'confirmation mismatch' => [['password_confirmation' => 'different'], ['password']],
        ];
    }

    #[DataProvider('invalidRegistration')]
    public function test_invalid_registration_has_no_account_otp_or_email_effect(array $changes, array $fields): void
    {
        Http::fake();
        $this->postJson(route('register.post'), $this->payload($changes))->assertUnprocessable()->assertJsonValidationErrors($fields);
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 0);
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_minimum_password_and_maximum_name_are_accepted(): void
    {
        config(['services.brevo.api_key' => 'test-brevo-key']);
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => 'test-message'])]);
        $this->post(route('register.post'), $this->payload(['nama' => str_repeat('a', 255), 'password' => '123456', 'password_confirmation' => '123456']))
            ->assertRedirect(route('register.verify'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 1);
    }

    public function test_duplicate_email_and_phone_are_rejected_without_overwriting_existing_identity(): void
    {
        $user = $this->identity(['email' => 'budi@example.com', 'phone_number' => '081234567891']);
        Http::fake();
        $this->postJson(route('register.post'), $this->payload())->assertUnprocessable()->assertJsonValidationErrors(['email', 'no_hp']);
        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertDatabaseCount('pengguna', 1);
        $this->assertDatabaseCount('verifikasi_otp', 0);
        Http::assertNothingSent();
    }

    public static function deliveryFailures(): array
    {
        return [['missing-key'], ['400'], ['500'], ['timeout']];
    }

    #[DataProvider('deliveryFailures')]
    public function test_delivery_failure_cleans_pending_registration_and_otp(string $failure): void
    {
        config(['services.brevo.api_key' => $failure === 'missing-key' ? '' : 'test-brevo-key']);
        Http::fake(['api.brevo.com/v3/smtp/email' => $failure === 'timeout' ? Http::failedConnection() : Http::response(['message' => 'Delivery unavailable'], $failure === '400' ? 400 : 500)]);
        $this->from(route('register'))->post(route('register.post'), $this->payload())
            ->assertRedirect(route('register'))->assertSessionHasErrors('email')->assertSessionMissing('register_pending');
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 0);
        $this->assertGuest();
    }

    public function test_public_mass_assignment_cannot_inject_privileged_identity_fields(): void
    {
        $user = Pengguna::create(['name' => 'Attacker', 'email' => 'attacker@example.com', 'phone_number' => '081234560001', 'password' => 'secret123', 'role' => 'admin', 'google_id' => 'injected']);
        $this->assertSame('pelanggan', $user->fresh()->role);
        $this->assertNull($user->fresh()->google_id);
    }
}
