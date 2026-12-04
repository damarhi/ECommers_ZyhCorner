<?php

namespace Tests\Feature\Identity;

use App\Models\VerifikasiOtp;
use App\Models\Pengguna;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class OtpVerificationTest extends IdentityTestCase
{
    public static function flows(): array
    {
        return [['register'], ['google']];
    }

    private function routeFor(string $flow, string $action = 'post'): string
    {
        return route(($flow === 'register' ? 'register.verify' : 'login.google.verify').($action === 'form' ? '' : '.'.$action));
    }

    private function pendingKey(string $flow): string
    {
        return $flow === 'register' ? 'register_pending' : 'google_register_pending';
    }

    #[DataProvider('flows')]
    public function test_correct_code_creates_customer_authenticates_and_cannot_be_replayed(string $flow): void
    {
        $this->pendingOtp($flow);
        $this->get($this->routeFor($flow, 'form'))->assertOk()->assertSee('new@example.com');
        $this->post($this->routeFor($flow), ['otp' => '654321'])->assertRedirect('/')->assertSessionMissing($this->pendingKey($flow));
        $user = Pengguna::where('email', 'new@example.com')->firstOrFail();
        $this->assertSame('pelanggan', $user->role);
        $this->assertSame('New Pelanggan', $user->name);
        $this->assertAuthenticatedAs($user);
        if ($flow === 'register') {
            $this->assertTrue(Hash::check('secret123', $user->password));
        } else {
            $this->assertSame('google-new', $user->google_id);
        }
        $this->assertDatabaseCount('verifikasi_otp', 0);
        $this->post(route('logout'));
        $this->post($this->routeFor($flow), ['otp' => '654321'])
            ->assertRedirect(route($flow === 'register' ? 'register' : 'login'))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('pengguna', 1);
        $this->assertGuest();
    }

    public static function expiryBoundaries(): array
    {
        return [
            ['register', -1, true], ['register', 0, true], ['register', 1, false],
            ['google', -1, true], ['google', 0, true], ['google', 1, false],
        ];
    }

    #[DataProvider('expiryBoundaries')]
    public function test_code_expiry_is_inclusive_until_its_expiration_instant(string $flow, int $secondsAfterExpiry, bool $accepted): void
    {
        $otp = $this->pendingOtp($flow);
        $this->travelTo($otp->expires_at->copy()->addSeconds($secondsAfterExpiry));
        $response = $this->post($this->routeFor($flow), ['otp' => '654321']);
        if ($accepted) {
            $response->assertRedirect('/');
            $this->assertAuthenticated();
            $this->assertDatabaseCount('pengguna', 1);
        } else {
            $response->assertSessionHasErrors('otp');
            $this->assertGuest();
            $this->assertDatabaseCount('pengguna', 0);
        }
        $this->assertDatabaseCount('verifikasi_otp', 0);
    }

    #[DataProvider('flows')]
    public function test_fifth_wrong_code_invalidates_otp_and_correct_code_no_longer_authenticates(string $flow): void
    {
        $this->pendingOtp($flow);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post($this->routeFor($flow), ['otp' => '111111'])->assertSessionHasErrors('otp');
            if ($attempt < 5) {
                $this->assertSame($attempt, VerifikasiOtp::findOrFail('new@example.com')->attempts);
            }
        }
        $this->assertDatabaseCount('verifikasi_otp', 0);
        $this->post($this->routeFor($flow), ['otp' => '654321'])->assertSessionHasErrors('otp');
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertGuest();
    }

    public static function malformedCodes(): array
    {
        $cases = [];
        foreach (['register', 'google'] as $flow) {
            foreach ([null, '12345', '1234567', 'abcdef', ['654321']] as $index => $code) {
                $cases[$flow.' '.$index] = [$flow, $code];
            }
        }
        return $cases;
    }

    #[DataProvider('malformedCodes')]
    public function test_malformed_code_is_rejected_without_consuming_attempts(string $flow, mixed $code): void
    {
        $this->pendingOtp($flow);
        $this->postJson($this->routeFor($flow), ['otp' => $code])->assertUnprocessable()->assertJsonValidationErrors('otp');
        $this->assertSame(0, VerifikasiOtp::findOrFail('new@example.com')->attempts);
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertGuest();
    }

    #[DataProvider('flows')]
    public function test_missing_pending_session_cannot_verify_view_or_resend(string $flow): void
    {
        $destination = route($flow === 'register' ? 'register' : 'login');
        $this->get($this->routeFor($flow, 'form'))->assertRedirect($destination)->assertSessionHasErrors('email');
        $this->post($this->routeFor($flow), ['otp' => '654321'])->assertRedirect($destination)->assertSessionHasErrors('email');
        $this->postJson($this->routeFor($flow, 'resend'))->assertUnprocessable()->assertJsonPath('success', false);
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 0);
    }

    #[DataProvider('flows')]
    public function test_resend_cooldown_then_replaces_old_code_resets_attempts_and_delivers_new_code(string $flow): void
    {
        config(['services.brevo.api_key' => 'test-brevo-key']);
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => 'test-message'])]);
        $this->pendingOtp($flow, ['otp_code' => '000000', 'attempts' => 3]);
        $this->travel(29)->seconds();
        $this->postJson($this->routeFor($flow, 'resend'))->assertTooManyRequests()->assertJsonPath('success', false);
        Http::assertNothingSent();
        $this->assertSame(3, VerifikasiOtp::findOrFail('new@example.com')->attempts);
        $this->travel(1)->seconds();
        $this->postJson($this->routeFor($flow, 'resend'))->assertOk()->assertJsonPath('success', true);
        $otp = VerifikasiOtp::findOrFail('new@example.com');
        $this->assertSame(0, $otp->attempts);
        $this->assertNotSame('000000', (string) $otp->otp_code);
        $this->assertTrue($otp->expires_at->equalTo(now()->addMinutes(5)));
        Http::assertSent(fn ($request) => $request['to'][0]['email'] === 'new@example.com' && str_contains($request['htmlContent'], (string) $otp->otp_code));
        $this->post($this->routeFor($flow), ['otp' => '000000'])->assertSessionHasErrors('otp');
        $this->assertDatabaseCount('pengguna', 0);
        $this->post($this->routeFor($flow), ['otp' => (string) $otp->otp_code])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    #[DataProvider('flows')]
    public function test_resend_provider_failure_reports_failure_without_authenticating_or_creating_account(string $flow): void
    {
        config(['services.brevo.api_key' => 'test-brevo-key']);
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['message' => 'Unavailable'], 503)]);
        $this->pendingOtp($flow);
        $this->travel(30)->seconds();
        $this->postJson($this->routeFor($flow, 'resend'))->assertStatus(500)->assertJsonPath('success', false);
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertGuest();
    }

    #[DataProvider('flows')]
    public function test_otp_verification_route_is_throttled_even_when_session_is_missing(string $flow): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post($this->routeFor($flow), ['otp' => '654321'])->assertRedirect();
        }
        $this->post($this->routeFor($flow), ['otp' => '654321'])->assertTooManyRequests();
        $this->assertDatabaseCount('pengguna', 0);
    }

    #[DataProvider('flows')]
    public function test_resend_route_is_throttled_independently_of_database_cooldown(string $flow): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson($this->routeFor($flow, 'resend'))->assertUnprocessable();
        }
        $this->postJson($this->routeFor($flow, 'resend'))->assertTooManyRequests();
    }
}
