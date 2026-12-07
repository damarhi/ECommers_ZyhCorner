<?php

namespace Tests\Feature\Identity;

use App\Mail\SuratOtp;
use App\Models\VerifikasiOtp;
use App\Models\Pengguna;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;

class GoogleAuthenticationTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test-secret', 'services.google.redirect' => route('login.google.callback')]);
    }

    private function provider(array $profile = [], mixed $token = null, int $tokenStatus = 200, int $profileStatus = 200, bool $mailFails = false): void
    {
        if ($mailFails) {
            config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '']);
        } else {
            Mail::fake();
        }
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response($token ?? ['access_token' => 'test-token'], $tokenStatus),
            'www.googleapis.com/oauth2/v3/userinfo' => Http::response(array_replace(['sub' => 'google-id', 'email' => 'google@example.com', 'name' => 'Google Pelanggan', 'email_verified' => true], $profile), $profileStatus),
        ]);
    }

    private function googleCallback(string $route = 'login.google.callback')
    {
        return $this->withSession(['google_oauth_state' => 'valid-state'])->get(route($route, ['code' => 'test-code', 'state' => 'valid-state']));
    }

    public function test_redirect_builds_consent_request_with_one_use_state_and_explicit_configuration(): void
    {
        $response = $this->get(route('login.google'))->assertRedirect();
        $url = $response->headers->get('Location');
        $this->assertSame('accounts.google.com', parse_url($url, PHP_URL_HOST));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('test-client', $query['client_id']);
        $this->assertSame(route('login.google.callback'), $query['redirect_uri']);
        $this->assertSame('openid profile email', $query['scope']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame(session('google_oauth_state'), $query['state']);
        $this->assertNotEmpty($query['state']);
    }

    public function test_missing_client_id_returns_actionable_login_error_without_provider_request(): void
    {
        config(['services.google.client_id' => '']);
        Http::fake();
        $this->get(route('login.google'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        Http::assertNothingSent();
        $this->assertGuest();
    }

    public static function invalidCallbacks(): array
    {
        return [
            'missing code' => [[], 'valid-state'],
            'missing incoming state' => [['code' => 'test-code'], 'valid-state'],
            'wrong state' => [['code' => 'test-code', 'state' => 'wrong'], 'valid-state'],
            'missing stored state' => [['code' => 'test-code', 'state' => 'valid-state'], null],
        ];
    }

    #[DataProvider('invalidCallbacks')]
    public function test_invalid_oauth_callback_cannot_reach_provider_or_create_identity(array $query, ?string $state): void
    {
        Http::fake();
        if ($state !== null) {
            $this->withSession(['google_oauth_state' => $state]);
        }
        $this->get(route('login.google.callback', $query))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        Http::assertNothingSent();
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 0);
        $this->assertGuest();
    }

    public static function callbackRoutes(): array
    {
        return [['login.google.callback'], ['login']];
    }

    #[DataProvider('callbackRoutes')]
    public function test_existing_customer_authenticates_without_otp_and_state_cannot_be_replayed(string $route): void
    {
        $user = $this->identity(['email' => 'google@example.com', 'google_id' => 'google-id']);
        $this->provider();
        $this->googleCallback($route)->assertRedirect('/')->assertSessionMissing('google_oauth_state');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('verifikasi_otp', 0);
        Http::assertSentCount(2);
        $this->post(route('logout'));
        $this->get(route($route, ['code' => 'test-code', 'state' => 'valid-state']))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        Http::assertSentCount(2);
        $this->assertGuest();
    }

    public function test_existing_customer_email_is_linked_without_creating_duplicate_or_changing_password(): void
    {
        $user = $this->identity(['email' => 'google@example.com', 'google_id' => null]);
        $password = $user->password;
        $this->provider();
        $this->googleCallback()->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-id', $user->fresh()->google_id);
        $this->assertSame($password, $user->fresh()->password);
        $this->assertDatabaseCount('pengguna', 1);
    }

    public function test_unlinked_admin_cannot_be_auto_linked_or_authenticated(): void
    {
        $user = $this->identity(['email' => 'google@example.com', 'role' => 'admin', 'google_id' => null]);
        $this->provider();
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertNull($user->fresh()->google_id);
        $this->assertGuest();
        $this->assertDatabaseCount('verifikasi_otp', 0);
    }

    public function test_blocked_customer_callback_cannot_authenticate_or_send_otp(): void
    {
        $user = $this->identity(['email' => 'google@example.com', 'google_id' => 'google-id']);
        $this->customer($user, ['status' => 'Blocked']);
        $this->provider();
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseCount('verifikasi_otp', 0);
        Http::assertSentCount(2);
    }

    public function test_new_google_identity_requires_delivered_otp_before_account_creation(): void
    {
        $this->provider();
        $this->googleCallback()->assertRedirect(route('login.google.verify'))
            ->assertSessionHas('google_register_pending', ['name' => 'Google Pelanggan', 'email' => 'google@example.com', 'google_id' => 'google-id']);
        $this->assertGuest();
        $this->assertDatabaseCount('pengguna', 0);
        $otp = VerifikasiOtp::findOrFail('google@example.com');
        $this->assertTrue($otp->expires_at->equalTo(now()->addMinutes(5)));
        Mail::assertSent(SuratOtp::class, fn (SuratOtp $mail) => $mail->hasTo('google@example.com') && $mail->otp === (string) $otp->otp_code);
        $this->post(route('login.google.verify.post'), ['otp' => (string) $otp->otp_code])
            ->assertRedirect('/')->assertSessionMissing('google_register_pending');
        $user = Pengguna::where('email', 'google@example.com')->firstOrFail();
        $this->assertSame('google-id', $user->google_id);
        $this->assertDatabaseHas('pelanggan', [
            'user_id' => $user->user_id,
            'name' => $user->name,
            'status' => 'Active',
        ]);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('verifikasi_otp', 0);
    }

    public static function providerFailures(): array
    {
        return [
            'token unauthorized' => [[], ['error' => 'invalid_grant'], 400, 200],
            'token unavailable' => [[], [], 503, 200],
            'missing access token' => [[], [], 200, 200],
            'profile forbidden' => [[], null, 200, 403],
            'profile unavailable' => [[], null, 200, 503],
            'missing email' => [['email' => null], null, 200, 200],
            'missing subject' => [['sub' => null], null, 200, 200],
            'unverified email' => [['email_verified' => false], null, 200, 200],
        ];
    }

    #[DataProvider('providerFailures')]
    public function test_provider_rejection_or_incomplete_identity_never_creates_or_authenticates_account(array $profile, mixed $token, int $tokenStatus, int $profileStatus): void
    {
        $this->provider($profile, $token, $tokenStatus, $profileStatus);
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertSessionMissing('google_register_pending');
        $this->assertGuest();
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 0);
    }

    public function test_google_registration_delivery_failure_removes_pending_identity_and_otp(): void
    {
        $this->provider(mailFails: true);
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertSessionMissing('google_register_pending');
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 0);
        $this->assertGuest();
    }

    public static function connectionFailures(): array
    {
        return [['token'], ['profile']];
    }

    #[DataProvider('connectionFailures')]
    public function test_google_connection_failure_returns_login_error_without_partial_identity(string $stage): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => $stage === 'token' ? Http::failedConnection() : Http::response(['access_token' => 'test-token']),
            'www.googleapis.com/oauth2/v3/userinfo' => Http::failedConnection(),
        ]);
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertSessionMissing('google_oauth_state');
        $this->assertDatabaseCount('pengguna', 0);
        $this->assertDatabaseCount('verifikasi_otp', 0);
        $this->assertGuest();
    }
}
