<?php

namespace Tests\Feature\Identity;

use App\Models\Cassier;
use App\Models\Customer;
use PHPUnit\Framework\Attributes\DataProvider;

class AccountStatusTest extends IdentityTestCase
{
    public function test_active_customer_authenticates_and_unblocked_customer_can_retry(): void
    {
        $user = $this->identity();
        $customer = $this->customer($user, ['status' => 'Blocked']);
        $this->from(route('login'))->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $customer->update(['status' => 'Active']);
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public static function phoneMatches(): array
    {
        return [
            'local' => ['081234567890', true],
            'country prefix' => ['6281234567890', true],
            'plus prefix' => ['+6281234567890', true],
            'substring is unrelated' => ['0812345678901', false],
        ];
    }

    #[DataProvider('phoneMatches')]
    public function test_legacy_block_lookup_uses_exact_normalized_phone(string $contact, bool $blocked): void
    {
        $user = $this->identity(['no_hp' => '081234567890']);
        Customer::create(['name' => 'Legacy', 'contact' => $contact, 'status' => 'Blocked']);
        $response = $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123']);
        if ($blocked) {
            $response->assertSessionHasErrors('email');
            $this->assertGuest();
        } else {
            $response->assertRedirect('/');
            $this->assertAuthenticatedAs($user);
        }
    }

    public function test_another_linked_customers_phone_does_not_block_this_account(): void
    {
        $user = $this->identity();
        $other = $this->identity();
        $this->customer($other, ['contact' => $user->no_hp, 'status' => 'Blocked']);
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public static function staffRoles(): array
    {
        return [['admin'], ['kasir']];
    }

    #[DataProvider('staffRoles')]
    public function test_customer_block_records_do_not_disable_staff(string $role): void
    {
        $user = $this->identity(['role' => $role]);
        $this->customer($user, ['status' => 'Blocked']);
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_deactivated_cashier_cannot_login_and_reactivation_restores_access(): void
    {
        $user = $this->identity(['role' => 'kasir']);
        $cashier = Cassier::create(['name' => $user->nama, 'email' => $user->email, 'password' => $user->password, 'status' => 'Deactive']);
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $cashier->update(['status' => 'Active']);
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public static function responseFormats(): array
    {
        return [['html'], ['json']];
    }

    #[DataProvider('responseFormats')]
    public function test_blocking_an_authenticated_customer_terminates_the_next_request(string $format): void
    {
        $user = $this->identity();
        $customer = $this->customer($user);
        $this->actingAs($user)->get('/')->assertOk();
        $customer->update(['status' => 'Blocked']);
        $response = $format === 'json' ? $this->getJson(route('customer.addresses.index')) : $this->get('/');
        if ($format === 'json') {
            $response->assertForbidden()->assertJsonStructure(['message']);
        } else {
            $response->assertRedirect(route('login'))->assertSessionHasErrors('email');
        }
        $this->assertGuest();
        $this->assertDatabaseCount('user_addresses', 0);
    }
}
