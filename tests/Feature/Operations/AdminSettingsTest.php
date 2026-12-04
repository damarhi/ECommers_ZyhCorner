<?php

namespace Tests\Feature\Operations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Pengguna;
use Illuminate\Support\Facades\Hash;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_access_settings_page(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('settings.index'));

        $response->assertStatus(200);
        $response->assertSee('Pengaturan Admin', false);
    }

    public function test_admin_can_update_profile_info(): void
    {
        $admin = Pengguna::factory()->create([
            'name' => 'Admin Lama',
            'email' => 'adminlama@gmail.com',
            'phone_number' => '081111111111',
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->post(route('settings.profile.update'), [
            'nama' => 'Admin Baru',
            'email' => 'adminbaru@gmail.com',
            'no_hp' => '082222222222',
        ]);

        $response->assertRedirect(route('settings.index'));

        $this->assertDatabaseHas('pengguna', [
            'user_id' => $admin->user_id,
            'name' => 'Admin Baru',
            'email' => 'adminbaru@gmail.com',
        ]);
    }

    public function test_admin_can_update_password(): void
    {
        $admin = Pengguna::factory()->create([
            'password' => Hash::make('oldpassword'),
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->post(route('settings.password.update'), [
            'current_password' => 'oldpassword',
            'new_password' => 'newsecretpassword',
            'new_password_confirmation' => 'newsecretpassword',
        ]);

        $response->assertRedirect(route('settings.index'));

        $admin->refresh();
        $this->assertTrue(Hash::check('newsecretpassword', $admin->password));
    }

    public function test_admin_can_update_store_info(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->post(route('settings.store.update'), [
            'store_name' => 'Zyh Corner Official Store',
            'store_phone' => '081299998888',
            'store_email' => 'help@zyhcorner.com',
            'store_address' => 'Jl. Merdeka No. 45, Subang',
            'store_hours' => 'Senin - Sabtu (08:00 - 20:00)',
        ]);

        $response->assertRedirect(route('settings.index') . '#store-tab');
        $this->assertEquals('Zyh Corner Official Store', session('store_name'));
    }

    public function test_incorrect_current_password_leaves_password_unchanged(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin', 'password' => Hash::make('original123')]);
        $this->actingAs($admin)->post(route('settings.password.update'), ['current_password' => 'wrong', 'new_password' => 'replacement123', 'new_password_confirmation' => 'replacement123'])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('original123', $admin->fresh()->password));
    }

    public function test_duplicate_profile_email_is_rejected_without_changing_identity(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);
        $other = Pengguna::factory()->create();
        $this->actingAs($admin)->postJson(route('settings.profile.update'), ['nama' => 'Changed', 'email' => $other->email])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame($admin->email, $admin->fresh()->email);
        $this->assertSame($admin->name, $admin->fresh()->name);
    }

    public function test_cashier_cannot_change_store_bank_information(): void
    {
        $this->actingAs($this->createStaff(['role' => 'kasir']))->postJson(route('settings.store.update'), ['bank_account_number' => '123456'])->assertForbidden();
        $this->assertDatabaseMissing('pengaturan_toko', ['key' => 'bank_account_number']);
    }

    public function test_invalid_store_fields_do_not_partially_persist(): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))->postJson(route('settings.store.update'), ['store_name' => 'Changed', 'store_phone' => '08123456789', 'store_email' => 'invalid', 'store_address' => 'Address', 'bank_account_number' => '=SUM(1)'])->assertUnprocessable()->assertJsonValidationErrors(['store_email', 'bank_account_number']);
        $this->assertDatabaseMissing('pengaturan_toko', ['key' => 'store_name', 'value' => 'Changed']);
    }

    public function test_bank_settings_strip_html_and_preserve_formatted_account_number(): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))->post(route('settings.store.update'), [
            'store_name' => 'Zyh Corner',
            'store_phone' => '081234567890',
            'store_email' => 'store@example.test',
            'store_address' => 'Store address',
            'bank_name' => '<script>alert("xss")</script>Bank Central Asia (BCA)',
            'bank_account_number' => '8295-0192-38',
            'bank_account_holder' => '<b>ZYH CORNER PASTRY</b>',
        ])->assertRedirect(route('settings.index') . '#store-tab')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pengaturan_toko', ['key' => 'bank_name', 'value' => 'Bank Central Asia (BCA)']);
        $this->assertDatabaseHas('pengaturan_toko', ['key' => 'bank_account_number', 'value' => '8295-0192-38']);
        $this->assertDatabaseHas('pengaturan_toko', ['key' => 'bank_account_holder', 'value' => 'ZYH CORNER PASTRY']);
    }

    public function test_cashier_self_profile_update_synchronizes_only_linked_profile_despite_email_drift(): void
    {
        $user = $this->createStaff(['role' => 'kasir']);
        $other = $this->createStaff(['role' => 'kasir']);
        $profile = \App\Models\Kasir::where('user_id', $user->user_id)->firstOrFail();
        $otherProfile = \App\Models\Kasir::where('user_id', $other->user_id)->firstOrFail();
        $profile->update(['email' => 'stale@example.test']);
        $otherProfile->update(['email' => $user->email]);
        $beforeOther = $otherProfile->fresh()->getAttributes();

        $this->actingAs($user)->post(route('settings.profile.update'), ['nama' => 'Changed cashier', 'email' => 'changed@example.test', 'no_hp' => '081234567890'])
            ->assertRedirect(route('settings.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pengguna', ['user_id' => $user->user_id, 'name' => 'Changed cashier', 'email' => 'changed@example.test']);
        $this->assertDatabaseHas('kasir', ['id' => $profile->id, 'user_id' => $user->user_id, 'name' => 'Changed cashier', 'email' => 'changed@example.test']);
        $this->assertSame($beforeOther, $otherProfile->fresh()->getAttributes());
    }

    public function test_cashier_self_profile_failure_rolls_back_user_and_profile_changes(): void
    {
        $user = $this->createStaff(['role' => 'kasir']);
        $profile = \App\Models\Kasir::where('user_id', $user->user_id)->firstOrFail();
        $beforeUser = $user->fresh()->getAttributes();
        $beforeProfile = $profile->fresh()->getAttributes();
        $this->actingAs($user);
        $dispatcher = \App\Models\Kasir::getEventDispatcher();
        \App\Models\Kasir::setEventDispatcher(clone $dispatcher);
        \App\Models\Kasir::updated(static fn () => throw new \RuntimeException('Profile update failed'));
        try {
            $this->post(route('settings.profile.update'), ['nama' => 'Failed', 'email' => 'failed@example.test'])->assertServerError();
        } finally {
            \App\Models\Kasir::setEventDispatcher($dispatcher);
        }
        $this->assertSame($beforeUser, $user->fresh()->getAttributes());
        $this->assertSame($beforeProfile, $profile->fresh()->getAttributes());
    }

    public function test_cashier_self_password_change_updates_only_user_credentials(): void
    {
        $user = $this->createStaff(['role' => 'kasir', 'password' => Hash::make('original123')]);
        $profile = \App\Models\Kasir::where('user_id', $user->user_id)->firstOrFail();
        $beforeProfile = $profile->fresh()->getAttributes();
        $this->actingAs($user)->post(route('settings.password.update'), ['current_password' => 'original123', 'new_password' => 'replacement123', 'new_password_confirmation' => 'replacement123'])
            ->assertRedirect(route('settings.index'))->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('replacement123', $user->fresh()->password));
        $this->assertSame($beforeProfile, $profile->fresh()->getAttributes());
    }
}
