<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Cassier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CassierSeeder extends Seeder
{
    /**
     * Seed the cassiers table with realistic cashier accounts.
     */
    public function run(): void
    {
        $cassiers = [
            [
                'name'     => 'Kasir Pagi - Rina',
                'email'    => 'kasir.rina@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Active',
                'no_hp'    => 81298765432,
            ],
            [
                'name'     => 'Kasir Siang - Dimas',
                'email'    => 'kasir.dimas@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Active',
                'no_hp'    => 81298765433,
            ],
            [
                'name'     => 'Kasir Malam - Sarah',
                'email'    => 'kasir.sarah@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Active',
                'no_hp'    => 81298765434,
            ],
            [
                'name'     => 'Kasir Cadangan - Eko',
                'email'    => 'kasir.eko@zyhcorner.com',
                'password' => 'kasir123',
                'status'   => 'Deactive',
                'no_hp'    => 81298765435,
            ],
        ];

        foreach ($cassiers as $c) {
            DB::transaction(function () use ($c) {
                $user = User::where('email', $c['email'])->first();
                if ($user && $user->role !== 'kasir') {
                    throw new \RuntimeException('Seed cashier email belongs to a non-cashier user.');
                }
                $user ??= new User();
                $user->forceFill([
                    'nama' => $c['name'],
                    'email' => $c['email'],
                    'password' => Hash::make($c['password']),
                    'role' => 'kasir',
                    'no_hp' => $c['no_hp'],
                ])->save();
                Cassier::updateOrCreate(
                    ['user_id' => $user->user_id],
                    [
                        'name' => $user->nama,
                        'email' => $user->email,
                        'status' => $c['status'],
                        'image' => null,
                    ]
                );
            });
        }
    }
}
