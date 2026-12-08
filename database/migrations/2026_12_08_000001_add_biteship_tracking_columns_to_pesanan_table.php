<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('pesanan')) {
            return;
        }

        Schema::table('pesanan', function (Blueprint $table) {
            if (!Schema::hasColumn('pesanan', 'biteship_order_id')) {
                $table->string('biteship_order_id', 100)->nullable()->after('midtrans_order_id')->index();
            }
            if (!Schema::hasColumn('pesanan', 'no_resi')) {
                $table->string('no_resi', 100)->nullable()->after('biteship_order_id')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('pesanan')) {
            return;
        }

        Schema::table('pesanan', function (Blueprint $table) {
            foreach (['no_resi', 'biteship_order_id'] as $column) {
                if (Schema::hasColumn('pesanan', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
