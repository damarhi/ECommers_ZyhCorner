<?php

use App\Models\Pelanggan;
use App\Models\Pengguna;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Backfill Pelanggan profile rows for existing customer Pengguna accounts.
     */
    public function up(): void
    {
        Pengguna::where('role', 'pelanggan')
            ->orderBy('user_id')
            ->chunkById(100, function ($users): void {
                foreach ($users as $user) {
                    Pelanggan::sinkronkanUntukPengguna($user);
                }
            }, 'user_id');
    }

    /**
     * Non-destructive migration; nothing to drop on rollback.
     */
    public function down(): void
    {
        // Intentionally left blank to preserve customer profiles and order metrics.
    }
};
