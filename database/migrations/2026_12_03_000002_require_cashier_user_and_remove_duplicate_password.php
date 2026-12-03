<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $invalidProfiles = DB::table('cassiers')->leftJoin('users', 'users.user_id', '=', 'cassiers.user_id')
            ->where(function ($query) {
                $query->whereNull('users.user_id')->orWhere('users.role', '!=', 'kasir');
            })->exists();
        $missingProfiles = DB::table('users')->where('role', 'kasir')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('cassiers')->whereColumn('cassiers.user_id', 'users.user_id');
            })->exists();
        if ($invalidProfiles || $missingProfiles) {
            throw new RuntimeException('Reconcile cashier accounts with cashiers:link-users before finalizing the schema.');
        }
        Schema::table('cassiers', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->dropColumn('password');
        });
    }

    public function down(): void
    {
        Schema::table('cassiers', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('password')->nullable();
        });
    }
};
