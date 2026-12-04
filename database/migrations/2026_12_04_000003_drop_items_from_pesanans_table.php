<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $backfill = require __DIR__.'/2026_12_04_000002_backfill_detail_pesanan.php';
        $backfill->backfill(true, true);

        Schema::table('pesanans', function (Blueprint $table) {
            $table->dropColumn('items');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Legacy order items cannot be recovered by rolling back the schema.');
    }
};
