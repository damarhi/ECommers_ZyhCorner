<?php

namespace Tests\Feature\Identity;

use App\Models\Pelanggan;
use App\Models\VerifikasiOtp;
use App\Models\Pengguna;
use App\Models\AlamatPengguna;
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

    protected function identity(array $attributes = []): Pengguna
    {
        $number = Pengguna::count() + 1;

        return $this->createStaff(array_replace([
            'name' => 'Pelanggan '.$number,
            'email' => 'identity'.$number.'@example.com',
            'phone_number' => '081200000'.str_pad((string) $number, 3, '0', STR_PAD_LEFT),
            'role' => 'pelanggan',
            'password' => Hash::make('secret123'),
        ], $attributes));
    }

    protected function customer(Pengguna $user, array $attributes = []): Pelanggan
    {
        return Pelanggan::create(array_replace([
            'user_id' => $user->user_id,
            'name' => $user->name,
            'contact' => $user->phone_number,
            'status' => 'Active',
        ], $attributes));
    }

    protected function address(Pengguna $user, array $attributes = []): AlamatPengguna
    {
        return AlamatPengguna::create(array_replace([
            'user_id' => $user->user_id,
            'label' => 'Rumah',
            'recipient_name' => $user->name,
            'recipient_phone' => $user->phone_number,
            'street_address' => 'Jl. Melati No. 1',
            'is_default' => true,
        ], $attributes));
    }

    protected function pendingOtp(string $flow = 'register', array $attributes = []): VerifikasiOtp
    {
        $pending = $flow === 'register'
            ? ['name' => 'New Pelanggan', 'email' => 'new@example.com', 'phone_number' => '081234567890', 'password_hash' => Hash::make('secret123')]
            : ['name' => 'New Pelanggan', 'email' => 'new@example.com', 'google_id' => 'google-new'];
        $this->withSession([$flow === 'register' ? 'register_pending' : 'google_register_pending' => $pending]);

        return VerifikasiOtp::create(array_replace([
            'email' => $pending['email'],
            'otp_code' => '654321',
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ], $attributes));
    }
}
