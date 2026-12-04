<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Pengguna;
use Illuminate\Support\Facades\Hash;

class PengisiPenggunaPelanggan extends Seeder
{
    /**
     * Seed the users table with dummy pelanggan (customer) accounts.
     */
    public function run(): void
    {
        $pelangganAccounts = [
            [
                'name'     => 'Siti Nurhaliza',
                'email'    => 'siti.nurhaliza@gmail.com',
                'phone_number'    => 81234567890,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Budi Santoso',
                'email'    => 'budi.santoso@gmail.com',
                'phone_number'    => 82345678901,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Dewi Lestari',
                'email'    => 'dewi.lestari@gmail.com',
                'phone_number'    => 83456789012,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Ahmad Hidayat',
                'email'    => 'ahmad.hidayat@gmail.com',
                'phone_number'    => 84567890123,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Rina Wulandari',
                'email'    => 'rina.wulandari@gmail.com',
                'phone_number'    => 85678901234,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Fajar Pratama',
                'email'    => 'fajar.pratama@gmail.com',
                'phone_number'    => 86789012345,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Lina Marlina',
                'email'    => 'lina.marlina@gmail.com',
                'phone_number'    => 87890123456,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Hendra Gunawan',
                'email'    => 'hendra.gunawan@gmail.com',
                'phone_number'    => 88901234567,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Maya Sari',
                'email'    => 'maya.sari@gmail.com',
                'phone_number'    => 89012345678,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
            [
                'name'     => 'Rizky Ramadhan',
                'email'    => 'rizky.ramadhan@gmail.com',
                'phone_number'    => 81123456789,
                'password' => Hash::make('password123'),
                'role'     => 'pelanggan',
            ],
        ];

        Pengguna::unguarded(function () use ($pelangganAccounts) {
            foreach ($pelangganAccounts as $account) {
                Pengguna::firstOrCreate(
                    ['email' => $account['email']],
                    $account
                );
            }
        });
    }
}
