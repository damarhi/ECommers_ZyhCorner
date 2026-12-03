<?php

namespace Tests\Feature\Identity;

use App\Models\Cassier;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class LoginSessionTest extends IdentityTestCase
{
    public static function roles(): array
    {
        return [
            'customer' => ['pelanggan', '/', 'Selamat datang kembali! Anda berhasil masuk.'],
            'admin' => ['admin', '/admin/dashboard', 'Selamat datang kembali Admin! Anda berhasil masuk.'],
            'cashier' => ['kasir', '/admin/dashboard', 'Selamat datang kembali Kasir! Anda berhasil masuk.'],
        ];
    }

    #[DataProvider('roles')]
    public function test_valid_credentials_authenticate_with_role_specific_destination(string $role, string $destination, string $message): void
    {
        $user = $this->identity(['role' => $role]);
        $this->withSession(['cart_marker' => 'keep']);
        $oldSession = session()->getId();
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])
            ->assertRedirect($destination)->assertSessionHas('success', $message)->assertSessionHas('cart_marker', 'keep');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSession, session()->getId());
    }

    public static function intentions(): array
    {
        return [
            'customer checkout' => ['pelanggan', '/checkout', '/checkout'],
            'customer admin denied' => ['pelanggan', '/admin/orders', '/'],
            'admin orders' => ['admin', '/admin/orders', '/admin/orders'],
            'admin customer denied' => ['admin', '/checkout', '/admin/dashboard'],
            'cashier orders' => ['kasir', '/admin/orders', '/admin/orders'],
            'cashier report denied' => ['kasir', '/admin/all-sales/report', '/admin/dashboard'],
            'cashier export denied' => ['kasir', '/admin/all-sales/export', '/admin/dashboard'],
            'cashier management denied' => ['kasir', '/admin/cassiers', '/admin/dashboard'],
            'customer external denied' => ['pelanggan', 'https://attacker.example/checkout', '/'],
            'admin external denied' => ['admin', '//attacker.example/admin/orders', '/admin/dashboard'],
            'cashier external denied' => ['kasir', 'https://attacker.example/admin/orders', '/admin/dashboard'],
        ];
    }

    #[DataProvider('intentions')]
    public function test_intended_destination_is_internal_and_role_appropriate(string $role, string $intended, string $destination): void
    {
        $user = $this->identity(['role' => $role]);
        $this->withSession(['url.intended' => $intended])->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])
            ->assertRedirect($destination)->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('roles')]
    public function test_guest_checkout_intention_survives_only_customer_login(string $role, string $destination, string $message): void
    {
        $user = $this->identity(['role' => $role]);
        $this->get(route('checkout'))->assertRedirect(route('login'));
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])
            ->assertRedirect($role === 'pelanggan' ? route('checkout') : '/admin/dashboard');
        if ($role !== 'pelanggan') {
            $this->get(route('checkout'))->assertForbidden();
            $this->get(route('dashboard'))->assertForbidden();
            $this->postJson(route('checkout.post'), ['items' => [['id' => 999, 'qty' => 1]], 'payment_method' => 'COD'])->assertForbidden();
            $this->assertDatabaseCount('pesanans', 0);
        }
    }

    public function test_invalid_credentials_do_not_authenticate_or_flash_password(): void
    {
        $user = $this->identity();
        $this->from(route('login'))->post(route('login.post'), ['email' => $user->email, 'password' => 'wrong'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertSessionHasInput('email', $user->email)->assertSessionMissing('_old_input.password');
        $this->assertGuest();
    }

    public function test_missing_credentials_are_validated(): void
    {
        $this->postJson(route('login.post'), [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_login_throttle_blocks_eleventh_attempt_then_recovers_after_one_minute(): void
    {
        $user = $this->identity();
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson(route('login.post'), ['email' => $user->email, 'password' => 'wrong'])->assertRedirect()->assertSessionHasErrors('email');
        }
        $this->postJson(route('login.post'), ['email' => strtoupper($user->email), 'password' => 'secret123'])->assertTooManyRequests();
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_invalidates_authentication_and_session_data(): void
    {
        $user = $this->identity();
        $this->actingAs($user)->withSession(['private_marker' => 'secret'])->post(route('logout'))
            ->assertRedirect(route('login'))->assertSessionMissing('private_marker')->assertSessionHas('success');
        $this->assertGuest();
        $this->getJson(route('customer.addresses.index'))->assertUnauthorized();
    }

    public function test_cashier_login_uses_user_credentials_and_linked_active_profile_not_email_match(): void
    {
        $user = $this->identity(['role' => 'kasir']);
        $profile = Cassier::where('user_id', $user->user_id)->firstOrFail();
        $profile->update(['email' => 'stale-mirror@example.test']);
        $other = $this->identity(['role' => 'kasir']);
        Cassier::where('user_id', $other->user_id)->update(['email' => $user->email, 'status' => 'Deactive']);

        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get(route('orders.index'))->assertOk();
    }
}
