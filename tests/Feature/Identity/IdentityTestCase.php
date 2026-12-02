<?php

namespace Tests\Feature\Identity;

use App\Models\Customer;
use App\Models\Otp;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

abstract class IdentityTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-20 10:00:00', 'UTC'));
        Mail::fake();
    }

    protected function identity(array $attributes = []): User
    {
        $number = User::count() + 1;

        return User::factory()->create(array_replace([
            'nama' => 'Customer '.$number,
            'email' => 'identity'.$number.'@example.com',
            'no_hp' => '081200000'.str_pad((string) $number, 3, '0', STR_PAD_LEFT),
            'role' => 'pelanggan',
            'password' => Hash::make('secret123'),
        ], $attributes));
    }

    protected function customer(User $user, array $attributes = []): Customer
    {
        return Customer::create(array_replace([
            'user_id' => $user->user_id,
            'name' => $user->nama,
            'contact' => $user->no_hp,
            'status' => 'Active',
        ], $attributes));
    }

    protected function address(User $user, array $attributes = []): UserAddress
    {
        return UserAddress::create(array_replace([
            'user_id' => $user->user_id,
            'label' => 'Rumah',
            'recipient_name' => $user->nama,
            'recipient_phone' => $user->no_hp,
            'street_address' => 'Jl. Melati No. 1',
            'is_default' => true,
        ], $attributes));
    }

    protected function pendingOtp(string $flow = 'register', array $attributes = []): Otp
    {
        $pending = $flow === 'register'
            ? ['nama' => 'New Customer', 'email' => 'new@example.com', 'no_hp' => '081234567890', 'password_hash' => Hash::make('secret123')]
            : ['nama' => 'New Customer', 'email' => 'new@example.com', 'google_id' => 'google-new'];
        $this->withSession([$flow === 'register' ? 'register_pending' : 'google_register_pending' => $pending]);

        return Otp::create(array_replace([
            'email' => $pending['email'],
            'otp_code' => '654321',
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ], $attributes));
    }
}
