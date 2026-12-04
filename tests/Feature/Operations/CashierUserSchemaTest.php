<?php

namespace Tests\Feature\Operations;

use App\Models\Pengguna;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CashierUserSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function insertProfile(?int $userId, string $email = 'profile@example.test'): void
    {
        DB::table('kasir')->insert(['user_id' => $userId, 'name' => 'Cashier', 'email' => $email, 'status' => 'Active']);
    }

    public function test_cashier_profile_requires_user_id(): void
    {
        $this->expectException(QueryException::class);
        $this->insertProfile(null);
    }

    public function test_cashier_profile_cannot_reference_nonexistent_user(): void
    {
        $this->expectException(QueryException::class);
        $this->insertProfile(999999);
    }

    public function test_one_user_cannot_have_two_cashier_profiles(): void
    {
        $user = $this->createStaff(['role' => 'kasir']);
        $this->expectException(QueryException::class);
        $this->insertProfile($user->user_id);
    }

    public function test_linked_user_deletion_is_restricted_until_profile_is_removed(): void
    {
        $user = $this->createStaff(['role' => 'kasir']);
        $this->expectException(QueryException::class);
        DB::table('pengguna')->where('user_id', $user->user_id)->delete();
    }

    public function test_final_schema_removes_duplicate_password_and_accepts_linked_profiles(): void
    {
        $final = require database_path('migrations/2026_12_03_000002_require_cashier_user_and_remove_duplicate_password.php');
        $final->down();
        $user = Pengguna::factory()->create(['role' => 'kasir']);
        DB::table('kasir')->insert(['user_id' => $user->user_id, 'name' => 'Cashier', 'email' => $user->email, 'password' => 'legacy', 'status' => 'Active']);
        $final->up();

        $this->assertFalse(Schema::hasColumn('kasir', 'password'));
        $this->assertDatabaseHas('kasir', ['user_id' => $user->user_id]);
        DB::table('kasir')->where('user_id', $user->user_id)->delete();
        $this->assertSame(1, DB::table('pengguna')->where('user_id', $user->user_id)->delete());
    }
    public function test_final_migration_rejects_unresolved_profiles_without_dropping_password(): void
    {
        $final = require database_path('migrations/2026_12_03_000002_require_cashier_user_and_remove_duplicate_password.php');
        $final->down();
        $this->insertProfile(null);
        try {
            $final->up();
            $this->fail('Finalization accepted an unresolved cashier.');
        } catch (\RuntimeException $error) {
            $this->assertTrue(Schema::hasColumn('kasir', 'password'));
            $this->assertDatabaseHas('kasir', ['user_id' => null]);
        }
    }

    public function test_final_migration_rejects_cashier_accounts_without_profiles(): void
    {
        $final = require database_path('migrations/2026_12_03_000002_require_cashier_user_and_remove_duplicate_password.php');
        $final->down();
        Pengguna::factory()->create(['role' => 'kasir']);
        $this->expectException(\RuntimeException::class);
        $final->up();
    }
}
