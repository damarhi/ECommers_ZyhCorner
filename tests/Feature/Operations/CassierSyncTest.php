<?php

namespace Tests\Feature\Operations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Cassier;
use Illuminate\Support\Facades\Hash;

class CassierSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_cassier_automatically_creates_user_record_with_kasir_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $response = $this->post(route('cassiers.store'), [
            'name' => 'Budi Kasir',
            'email' => 'budi.kasir@example.com',
            'password' => 'password123',
            'status' => 'Active'
        ]);

        $response->assertRedirect(route('cassiers.index'));

        // Assert Cassier is created
        $this->assertDatabaseHas('cassiers', [
            'name' => 'Budi Kasir',
            'email' => 'budi.kasir@example.com',
            'status' => 'Active'
        ]);

        // Assert corresponding User is created
        $this->assertDatabaseHas('users', [
            'nama' => 'Budi Kasir',
            'email' => 'budi.kasir@example.com',
            'role' => 'kasir',
            'no_hp' => null
        ]);

        // Verify password hashes check out
        $user = User::where('email', 'budi.kasir@example.com')->first();
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_adding_cassier_fails_if_email_already_taken_in_users(): void
    {
        // Create an existing user with the same email
        User::factory()->create([
            'email' => 'taken@example.com'
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $response = $this->post(route('cassiers.store'), [
            'name' => 'Budi Kasir',
            'email' => 'taken@example.com',
            'password' => 'password123',
            'status' => 'Active'
        ]);

        // Assert redirection back with validation errors
        $response->assertSessionHasErrors('email');
        
        // Assert no Cassier or secondary User is created
        $this->assertDatabaseMissing('cassiers', [
            'name' => 'Budi Kasir',
            'email' => 'taken@example.com'
        ]);
    }

    public function test_updating_cassier_automatically_updates_corresponding_user_record(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        // Pre-create Cassier and corresponding User
        $cassier = Cassier::create([
            'name' => 'Old Name',
            'email' => 'old.email@example.com',
            'password' => Hash::make('old_password'),
            'status' => 'Active'
        ]);

        $user = User::factory()->create([
            'nama' => 'Old Name',
            'email' => 'old.email@example.com',
            'password' => Hash::make('old_password'),
            'role' => 'kasir',
            'no_hp' => null
        ]);

        // Update the cashier
        $response = $this->put(route('cassiers.update', $cassier->id), [
            'name' => 'New Name',
            'email' => 'new.email@example.com',
            'password' => 'new_password123',
            'status' => 'Deactive'
        ]);

        $response->assertRedirect(route('cassiers.index'));

        // Assert Cassier is updated
        $cassier->refresh();
        $this->assertEquals('New Name', $cassier->name);
        $this->assertEquals('new.email@example.com', $cassier->email);
        $this->assertEquals('Deactive', $cassier->status);

        // Assert User is updated
        $user->refresh();
        $this->assertEquals('New Name', $user->nama);
        $this->assertEquals('new.email@example.com', $user->email);
        $this->assertTrue(Hash::check('new_password123', $user->password));
    }

    public function test_deleting_cassier_automatically_deletes_corresponding_user_record(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        // Pre-create Cassier and corresponding User
        $cassier = Cassier::create([
            'name' => 'Delete Me',
            'email' => 'delete.me@example.com',
            'password' => Hash::make('password'),
            'status' => 'Active'
        ]);

        $user = User::factory()->create([
            'nama' => 'Delete Me',
            'email' => 'delete.me@example.com',
            'password' => Hash::make('password'),
            'role' => 'kasir',
            'no_hp' => null
        ]);

        $response = $this->delete(route('cassiers.destroy', $cassier->id));

        $response->assertRedirect(route('cassiers.index'));

        // Assert both are deleted from DB
        $this->assertDatabaseMissing('cassiers', [
            'email' => 'delete.me@example.com'
        ]);

        $this->assertDatabaseMissing('users', [
            'email' => 'delete.me@example.com'
        ]);
    }

    public function test_invalid_staff_payload_does_not_create_either_identity(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->postJson(route('cassiers.store'), ['name' => '', 'email' => 'invalid', 'password' => '12345', 'status' => 'Blocked'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password', 'status']);
        $this->assertDatabaseCount('cassiers', 0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_blank_password_preserves_both_passwords_when_editing_staff(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $hash = Hash::make('unchanged123');
        $cassier = Cassier::create(['name' => 'Existing', 'email' => 'existing@example.test', 'password' => $hash, 'status' => 'Active']);
        $user = User::factory()->create(['role' => 'kasir', 'email' => $cassier->email, 'password' => $hash]);
        $this->actingAs($admin)->put(route('cassiers.update', $cassier->id), ['name' => 'Renamed', 'email' => $cassier->email, 'password' => '', 'status' => 'Active'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('unchanged123', $cassier->fresh()->password));
        $this->assertTrue(Hash::check('unchanged123', $user->fresh()->password));
    }

    public function test_cashier_cannot_create_staff(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'kasir']))->postJson(route('cassiers.store'), ['name' => 'Intruder', 'email' => 'intruder@example.test', 'password' => 'password123', 'status' => 'Active'])->assertForbidden();
        $this->assertDatabaseCount('cassiers', 0);
    }
}
