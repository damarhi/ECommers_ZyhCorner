<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Kasir;
use App\Models\Pengguna;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PengisiKasir extends Seeder
{
    /**
     * Seed the cassiers table with realistic cashier accounts.
     */
    public function run(): void
    {
        $cashiers = [
            [
                'name'     => 'Kasir Pagi - Rina',
                'email'    => 'kasir.rina@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Active',
                'phone_number'    => 81298765432,
            ],
            [
                'name'     => 'Kasir Siang - Dimas',
                'email'    => 'kasir.dimas@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Active',
                'phone_number'    => 81298765433,
            ],
            [
                'name'     => 'Kasir Malam - Sarah',
                'email'    => 'kasir.sarah@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Active',
                'phone_number'    => 81298765434,
            ],
            [
                'name'     => 'Kasir Cadangan - Eko',
                'email'    => 'kasir.eko@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Deactive',
                'phone_number'    => 81298765435,
            ],
        ];

        foreach ($cashiers as $c) {
            DB::transaction(function () use ($c) {
                $user = Pengguna::where('email', $c['email'])->first();
                if ($user && $user->role !== 'kasir') {
                    throw new \RuntimeException('Seed cashier email belongs to a non-cashier user.');
                }
                $user ??= new Pengguna();
                $user->forceFill([
                    'name' => $c['name'],
                    'email' => $c['email'],
                    'password' => Hash::make($c['password']),
                    'role' => 'kasir',
                    'phone_number' => $c['phone_number'],
                ])->save();
                Kasir::updateOrCreate(
                    ['user_id' => $user->user_id],
                    [
                        'name' => $user->name,
                        'email' => $user->email,
                        'status' => $c['status'],
                        'image' => null,
                    ]
                );
            });
        }
    }
}
