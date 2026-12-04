<?php

namespace Tests\Feature\Operations;

use App\Models\Kasir;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CassierSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_cassier_creates_linked_user_with_authoritative_credentials(): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->post(route('cassiers.store'), ['name' => 'Budi Kasir', 'email' => 'budi@example.test', 'password' => 'password123', 'status' => 'Active'])
            ->assertRedirect(route('kasir.index'));

        $cassier = Kasir::where('email', 'budi@example.test')->firstOrFail();
        $user = Pengguna::findOrFail($cassier->user_id);
        $this->assertSame('Budi Kasir', $user->name);
        $this->assertSame($user->email, $cassier->email);
        $this->assertSame('kasir', $user->role);
        $this->assertNull($user->phone_number);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public static function protectedRoles(): array
    {
        return ['admin' => ['admin'], 'customer' => ['pelanggan']];
    }

    #[DataProvider('protectedRoles')]
    public function test_adding_cassier_cannot_take_over_an_existing_account(string $role): void
    {
        $protected = Pengguna::factory()->create(['role' => $role, 'email' => 'taken@example.test']);
        $before = $protected->fresh()->getAttributes();
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->post(route('cassiers.store'), ['name' => 'Intruder', 'email' => $protected->email, 'password' => 'password123', 'status' => 'Active'])
            ->assertSessionHasErrors('email');

        $this->assertSame($before, $protected->fresh()->getAttributes());
        $this->assertDatabaseCount('kasir', 0);
        $this->assertDatabaseCount('pengguna', 2);
    }

    #[DataProvider('protectedRoles')]
    public function test_update_uses_linked_id_despite_profile_email_matching_another_role(string $role): void
    {
        $protected = Pengguna::factory()->create(['role' => $role, 'email' => 'collision@example.test']);
        $before = $protected->fresh()->getAttributes();
        $user = $this->createStaff(['role' => 'kasir', 'email' => 'actual@example.test']);
        $cassier = Kasir::where('user_id', $user->user_id)->firstOrFail();
        $cassier->update(['email' => $protected->email]);

        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->put(route('cassiers.update', $cassier->id), ['name' => 'Renamed Cashier', 'email' => 'changed@example.test', 'password' => 'new-password123', 'status' => 'Deactive'])
            ->assertRedirect(route('kasir.index'));

        $this->assertDatabaseHas('kasir', ['id' => $cassier->id, 'user_id' => $user->user_id, 'name' => 'Renamed Cashier', 'email' => 'changed@example.test', 'status' => 'Deactive']);
        $this->assertSame('Renamed Cashier', $user->fresh()->name);
        $this->assertSame('changed@example.test', $user->fresh()->email);
        $this->assertTrue(Hash::check('new-password123', $user->fresh()->password));
        $this->assertSame($before, $protected->fresh()->getAttributes());
    }

    #[DataProvider('protectedRoles')]
    public function test_update_cannot_change_cashier_email_to_another_accounts_email(string $role): void
    {
        $protected = Pengguna::factory()->create(['role' => $role]);
        $user = $this->createStaff(['role' => 'kasir']);
        $cassier = Kasir::where('user_id', $user->user_id)->firstOrFail();
        $beforeUser = $user->fresh()->getAttributes();
        $beforeCassier = $cassier->fresh()->getAttributes();
        $beforeProtected = $protected->fresh()->getAttributes();

        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->put(route('cassiers.update', $cassier->id), ['name' => 'Intruder', 'email' => $protected->email, 'password' => 'new-password123', 'status' => 'Deactive'])
            ->assertSessionHasErrors('email');

        $this->assertSame($beforeUser, $user->fresh()->getAttributes());
        $this->assertSame($beforeCassier, $cassier->fresh()->getAttributes());
        $this->assertSame($beforeProtected, $protected->fresh()->getAttributes());
    }

    public function test_deleting_cassier_deletes_linked_user_not_cashier_with_matching_email(): void
    {
        $user = $this->createStaff(['role' => 'kasir']);
        $other = $this->createStaff(['role' => 'kasir']);
        $cassier = Kasir::where('user_id', $user->user_id)->firstOrFail();
        $otherCassier = Kasir::where('user_id', $other->user_id)->firstOrFail();
        $otherCassier->update(['email' => 'other-mirror@example.test']);
        $cassier->update(['email' => $other->email]);

        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->delete(route('cassiers.destroy', $cassier->id))->assertRedirect(route('kasir.index'));

        $this->assertDatabaseMissing('kasir', ['id' => $cassier->id]);
        $this->assertDatabaseMissing('pengguna', ['user_id' => $user->user_id]);
        $this->assertDatabaseHas('pengguna', ['user_id' => $other->user_id]);
        $this->assertDatabaseHas('kasir', ['id' => $otherCassier->id, 'user_id' => $other->user_id]);
    }

    #[DataProvider('protectedRoles')]
    public function test_deletion_never_removes_admin_or_customer_with_matching_profile_email(string $role): void
    {
        $protected = Pengguna::factory()->create(['role' => $role]);
        $before = $protected->fresh()->getAttributes();
        $user = $this->createStaff(['role' => 'kasir']);
        $cassier = Kasir::where('user_id', $user->user_id)->firstOrFail();
        $cassier->update(['email' => $protected->email]);
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->delete(route('cassiers.destroy', $cassier->id))->assertRedirect(route('kasir.index'));

        $this->assertDatabaseMissing('pengguna', ['user_id' => $user->user_id]);
        $this->assertSame($before, $protected->fresh()->getAttributes());
    }

    public function test_invalid_staff_payload_does_not_create_either_identity(): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->postJson(route('cassiers.store'), ['name' => '', 'email' => 'invalid', 'password' => '12345', 'status' => 'Blocked'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password', 'status']);
        $this->assertDatabaseCount('kasir', 0);
        $this->assertDatabaseCount('pengguna', 1);
    }

    public function test_blank_password_preserves_authoritative_user_password_when_editing_staff(): void
    {
        $user = $this->createStaff(['role' => 'kasir', 'password' => Hash::make('unchanged123')]);
        $cassier = Kasir::where('user_id', $user->user_id)->firstOrFail();
        $hash = $user->password;
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))
            ->put(route('cassiers.update', $cassier->id), ['name' => 'Renamed', 'email' => $user->email, 'password' => '', 'status' => 'Active'])
            ->assertSessionHasNoErrors();
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_cashier_cannot_create_staff(): void
    {
        $this->actingAs($this->createStaff(['role' => 'kasir']))
            ->postJson(route('cassiers.store'), ['name' => 'Intruder', 'email' => 'intruder@example.test', 'password' => 'password123', 'status' => 'Active'])->assertForbidden();
        $this->assertDatabaseMissing('kasir', ['email' => 'intruder@example.test']);
    }

    public function test_creation_failure_rolls_back_user_and_profile(): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']));
        $dispatcher = Kasir::getEventDispatcher();
        Kasir::setEventDispatcher(clone $dispatcher);
        Kasir::created(static fn () => throw new \RuntimeException('Profile write failed'));
        try {
            $this->post(route('cassiers.store'), ['name' => 'Failed', 'email' => 'failed@example.test', 'password' => 'password123', 'status' => 'Active'])->assertServerError();
        } finally {
            Kasir::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseMissing('pengguna', ['email' => 'failed@example.test']);
        $this->assertDatabaseMissing('kasir', ['email' => 'failed@example.test']);
    }

    public function test_update_failure_rolls_back_both_identity_mirrors_and_password(): void
    {
        $user = $this->createStaff(['role' => 'kasir']);
        $cassier = Kasir::where('user_id', $user->user_id)->firstOrFail();
        $beforeUser = $user->fresh()->getAttributes();
        $beforeCassier = $cassier->fresh()->getAttributes();
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']));
        $dispatcher = Kasir::getEventDispatcher();
        Kasir::setEventDispatcher(clone $dispatcher);
        Kasir::updated(static fn () => throw new \RuntimeException('Profile write failed'));
        try {
            $this->put(route('cassiers.update', $cassier->id), ['name' => 'Failed', 'email' => 'failed@example.test', 'password' => 'new-password123', 'status' => 'Deactive'])->assertServerError();
        } finally {
            Kasir::setEventDispatcher($dispatcher);
        }
        $this->assertSame($beforeUser, $user->fresh()->getAttributes());
        $this->assertSame($beforeCassier, $cassier->fresh()->getAttributes());
    }

    public function test_user_deletion_failure_restores_deleted_profile(): void
    {
        $user = $this->createStaff(['role' => 'kasir']);
        $cassier = Kasir::where('user_id', $user->user_id)->firstOrFail();
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']));
        $dispatcher = Pengguna::getEventDispatcher();
        Pengguna::setEventDispatcher(clone $dispatcher);
        Pengguna::deleted(static fn () => throw new \RuntimeException('Pengguna deletion failed'));
        try {
            $this->delete(route('cassiers.destroy', $cassier->id))->assertServerError();
        } finally {
            Pengguna::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseHas('pengguna', ['user_id' => $user->user_id]);
        $this->assertDatabaseHas('kasir', ['id' => $cassier->id, 'user_id' => $user->user_id]);
    }
}
