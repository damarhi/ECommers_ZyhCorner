<?php

namespace Tests\Feature\Identity;

use App\Models\Pesanan;
use App\Models\AlamatPengguna;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class CustomerProfileTest extends IdentityTestCase
{
    public function test_dashboard_links_legacy_customer_by_phone_and_restores_profile_address(): void
    {
        $user = $this->identity(['phone_number' => '82345678901', 'address' => null]);
        $customer = \App\Models\Pelanggan::create(['name' => $user->name, 'contact' => '082345678901', 'location' => 'Bandung', 'status' => 'Active']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Bandung');

        $this->assertSame('Bandung', $user->fresh()->address);
        $this->assertSame($user->user_id, $customer->fresh()->user_id);
    }

    public function test_dashboard_without_address_offers_creation_instead_of_editing(): void
    {
        $user = $this->identity(['address' => null]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('Belum Ada Alamat Pengiriman')->assertSee('Tambah Alamat Sekarang')->assertDontSee('Ubah Alamat Utama');
        $this->assertDatabaseCount('alamat_pengguna', 0);
    }

    public function test_dashboard_shows_full_default_address_and_saved_addresses_without_disclosing_other_customers(): void
    {
        $user = $this->identity(['address' => 'Old address']);
        $this->address($user, ['label' => 'Rumah Utama', 'recipient_name' => 'Budi Merdeka', 'street_address' => 'Jl. Merdeka No. 45', 'destination_area_name' => 'Tampan, Pekanbaru', 'postal_code' => '28292']);
        $this->address($user, ['label' => 'Kantor Cabang', 'street_address' => 'Jl. Tuanku Tambusai No. 88', 'is_default' => false]);
        $other = $this->identity();
        $this->address($other, ['street_address' => 'Private Other Address']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('Rumah Utama')->assertSee('Utama')->assertSee('Budi Merdeka')->assertSee('Jl. Merdeka No. 45')
            ->assertSee('Tampan, Pekanbaru')->assertSee('28292')->assertSee('Ubah Alamat Utama')
            ->assertSee('Lihat Alamat Lainnya (1)')->assertSee('id="modalSavedAddresses"', false)
            ->assertSee('Alamat Tersimpan Lainnya')->assertSee('Kantor Cabang')->assertSee('Jl. Tuanku Tambusai No. 88')
            ->assertDontSee('Belum Ada Alamat Pengiriman')->assertDontSee('Private Other Address')
            ->assertDontSee('btn-detail-address')->assertDontSee('id="modalDetailAddress"', false);
    }

    public function test_settings_displays_customer_identity_and_owned_default_address_not_other_customers_data(): void
    {
        $user = $this->identity(['name' => 'Budi Santoso', 'email' => 'budi@example.com', 'address' => 'Old Address']);
        $this->address($user, ['street_address' => 'Jl. Sudirman No. 10', 'notes' => 'Pagar abu-abu dekat masjid']);
        $other = $this->identity();
        $this->address($other, ['street_address' => 'Private Other Address']);
        $this->actingAs($user)->get(route('settings'))->assertOk()->assertSee('Budi Santoso')->assertSee('budi@example.com')
            ->assertSee('Jl. Sudirman No. 10')->assertSee('Pagar abu-abu dekat masjid')->assertDontSee('Private Other Address');
        $this->get(route('settings'))->assertOk()
            ->assertSee('Profil Akun', false)->assertSee('Alamat Pengiriman', false)->assertSee('Keamanan & Sandi', false)
            ->assertSee('id="inputFullName"', false)->assertSee('value="Budi Santoso"', false)
            ->assertSee('id="inputAccountEmail"', false)->assertSee('id="inputAccountPhone"', false)
            ->assertSee('id="inputBillingStreet"', false)->assertSee('id="inputBillingNotes"', false)
            ->assertSee('id="inputCurrentPassword"', false)->assertSee('id="inputNewPassword"', false)->assertSee('id="inputConfirmPassword"', false)
            ->assertSee('Ganti Foto Profil')->assertDontSee('Chose Image')
            ->assertDontSee('inputBillingFirstName')->assertDontSee('inputBillingCompany')->assertDontSee('inputBillingDescribe');
        $this->assertSame('Jl. Sudirman No. 10', $user->fresh()->address);
    }

    public function test_legacy_profile_address_is_seeded_once_and_visible_in_address_book(): void
    {
        $user = $this->identity(['address' => 'Legacy Street']);
        $this->actingAs($user)->get(route('settings'))->assertOk()->assertSee('Legacy Street');
        $this->get(route('settings'))->assertOk();
        $this->getJson(route('customer.addresses.index'))->assertOk()->assertJsonCount(1, 'addresses')->assertJsonPath('addresses.0.street_address', 'Legacy Street')->assertJsonPath('addresses.0.is_default', true);
    }

    public function test_account_update_synchronizes_linked_customer_and_legacy_order_ownership_without_claiming_other_users_orders(): void
    {
        $user = $this->identity(['email' => 'old@example.com']);
        $customer = $this->customer($user);
        $other = $this->identity();
        $orders = [];
        foreach ([[$user->user_id, 'different@example.com'], [null, 'old@example.com'], [$other->user_id, 'old@example.com'], [null, 'unrelated@example.com']] as $index => [$owner, $email]) {
            $orders[] = Pesanan::create(['order_number' => '#PROFILE'.$index, 'user_id' => $owner, 'customer_name' => 'Buyer '.$index, 'buyer_email' => $email, 'total' => 10000, 'payment_status' => 'Pending', 'order_status' => 'pending']);
        }
        $this->actingAs($user)->postJson(route('settings.account'), ['nama' => 'Updated Customer', 'email' => 'new@example.com', 'no_hp' => '082222222222', 'role' => 'admin', 'google_id' => 'injected', 'user_id' => $other->user_id])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('user.nama', 'Updated Customer')->assertJsonMissingPath('user.password');
        $this->assertSame('pelanggan', $user->fresh()->role);
        $this->assertNull($user->fresh()->google_id);
        $this->assertSame('Updated Customer', $customer->fresh()->name);
        $this->assertSame('082222222222', $customer->fresh()->contact);
        foreach ([0, 1] as $index) {
            $this->assertSame($user->user_id, $orders[$index]->fresh()->user_id);
            $this->assertSame('new@example.com', $orders[$index]->fresh()->buyer_email);
        }
        $this->assertSame($other->user_id, $orders[2]->fresh()->user_id);
        $this->assertSame('old@example.com', $orders[2]->fresh()->buyer_email);
        $this->assertNull($orders[3]->fresh()->user_id);
        $this->assertSame('unrelated@example.com', $orders[3]->fresh()->buyer_email);
        $this->get(route('settings'))->assertOk()->assertSee('Updated Customer')->assertSee('new@example.com');
    }

    public static function invalidAccounts(): array
    {
        return [
            [['nama' => null], ['nama']],
            [['nama' => str_repeat('a', 256)], ['nama']],
            [['email' => 'invalid'], ['email']],
            [['no_hp' => 'not-a-phone'], ['no_hp']],
            [['email' => 'other@example.com', 'no_hp' => '081299999999'], ['email', 'no_hp']],
        ];
    }

    #[DataProvider('invalidAccounts')]
    public function test_invalid_or_duplicate_account_fields_leave_identity_unchanged(array $changes, array $errors): void
    {
        $user = $this->identity();
        $this->identity(['email' => 'other@example.com', 'phone_number' => '081299999999']);
        $customer = $this->customer($user);
        $original = $user->only(['name', 'email', 'phone_number']);
        $this->actingAs($user)->postJson(route('settings.account'), array_replace(['nama' => $user->name, 'email' => $user->email, 'no_hp' => $user->phone_number], $changes))->assertUnprocessable()->assertJsonValidationErrors($errors);
        $this->assertSame($original, $user->fresh()->only(['name', 'email', 'phone_number']));
        $this->assertSame($original['name'], $customer->fresh()->name);
    }

    public function test_customer_can_keep_own_unique_email_and_phone(): void
    {
        $user = $this->identity();
        $this->actingAs($user)->postJson(route('settings.account'), ['nama' => $user->name, 'email' => $user->email, 'no_hp' => $user->phone_number])->assertOk()->assertJsonPath('success', true);
    }

    public function test_billing_address_creates_then_updates_default_and_synchronizes_customer_without_overwriting_other_addresses(): void
    {
        $user = $this->identity(['address' => null]);
        $customer = $this->customer($user);
        $this->actingAs($user)->postJson(route('settings.address'), ['alamat' => 'Jl. Melati No. 45', 'notes' => 'Titip di security'])->assertOk()->assertJsonPath('success', true);
        $default = AlamatPengguna::where('user_id', $user->user_id)->sole();
        $other = $this->address($user, ['street_address' => 'Office', 'is_default' => false]);
        $this->postJson(route('settings.address'), ['alamat' => 'Jl. Baru'])->assertOk();
        $this->assertSame('Jl. Baru', $user->fresh()->address);
        $this->assertSame('Jl. Baru', $customer->fresh()->location);
        $this->assertSame('Jl. Baru', $default->fresh()->street_address);
        $this->assertSame('Titip di security', $default->fresh()->notes);
        $this->assertSame('Office', $other->fresh()->street_address);
        $this->postJson(route('settings.address'), ['alamat' => 'Jl. Baru', 'notes' => null])->assertOk();
        $this->assertNull($default->fresh()->notes);
    }

    public function test_invalid_billing_address_does_not_mutate_existing_default(): void
    {
        $user = $this->identity(['address' => 'Original']);
        $address = $this->address($user, ['street_address' => 'Original']);
        $this->actingAs($user)->postJson(route('settings.address'), ['alamat' => null, 'notes' => []])->assertUnprocessable()->assertJsonValidationErrors(['alamat', 'notes']);
        $this->assertSame('Original', $user->fresh()->address);
        $this->assertSame('Original', $address->fresh()->street_address);
    }

    public function test_password_change_accepts_minimum_length_and_new_password_authenticates_while_old_password_fails(): void
    {
        $user = $this->identity();
        $this->actingAs($user)->postJson(route('settings.password'), ['current_password' => 'secret123', 'new_password' => '123456', 'confirm_password' => '123456'])->assertOk()->assertJsonPath('success', true);
        $this->assertTrue(Hash::check('123456', $user->fresh()->password));
        $this->post(route('logout'));
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post(route('login.post'), ['email' => $user->email, 'password' => '123456'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public static function invalidPasswords(): array
    {
        return [
            [['current_password' => 'wrong'], 400, []],
            [['new_password' => '12345', 'confirm_password' => '12345'], 422, ['new_password']],
            [['new_password' => 'secret123', 'confirm_password' => 'secret123'], 422, ['new_password']],
            [['confirm_password' => 'different'], 422, ['confirm_password']],
            [['current_password' => null, 'new_password' => null, 'confirm_password' => null], 422, ['current_password', 'new_password', 'confirm_password']],
        ];
    }

    #[DataProvider('invalidPasswords')]
    public function test_invalid_password_changes_do_not_replace_existing_hash(array $changes, int $status, array $errors): void
    {
        $user = $this->identity();
        $hash = $user->password;
        $response = $this->actingAs($user)->postJson(route('settings.password'), array_replace(['current_password' => 'secret123', 'new_password' => 'newsecret', 'confirm_password' => 'newsecret'], $changes))->assertStatus($status);
        if ($errors !== []) {
            $response->assertJsonValidationErrors($errors);
        } else {
            $response->assertJsonPath('success', false);
        }
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_avatar_upload_replaces_owned_file_returns_public_url_and_preserves_another_customers_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('uploads/avatars/old.jpg', 'old');
        Storage::disk('public')->put('uploads/avatars/other.jpg', 'other');
        $user = $this->identity(['avatar' => 'storage/uploads/avatars/old.jpg']);
        $other = $this->identity(['avatar' => 'storage/uploads/avatars/other.jpg']);
        $this->actingAs($user)->post(route('settings.avatar'), ['avatar' => UploadedFile::fake()->image('profile.png'), 'user_id' => $other->user_id])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('avatar_url', fn ($url) => $url === asset($user->fresh()->avatar));
        $path = substr($user->fresh()->avatar, strlen('storage/'));
        Storage::disk('public')->assertExists($path);
        Storage::disk('public')->assertMissing('uploads/avatars/old.jpg');
        Storage::disk('public')->assertExists('uploads/avatars/other.jpg');
        $this->assertSame('storage/uploads/avatars/other.jpg', $other->fresh()->avatar);
    }

    public static function invalidAvatars(): array
    {
        return [['missing'], ['executable'], ['oversized']];
    }

    #[DataProvider('invalidAvatars')]
    public function test_invalid_avatar_never_replaces_or_deletes_existing_file(string $kind): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('uploads/avatars/original.jpg', 'original');
        $user = $this->identity(['avatar' => 'storage/uploads/avatars/original.jpg']);
        $payload = match ($kind) {
            'missing' => [],
            'executable' => ['avatar' => UploadedFile::fake()->createWithContent('avatar.php', '<?php echo 1;')],
            'oversized' => ['avatar' => UploadedFile::fake()->image('large.jpg')->size(2049)],
        };
        $this->actingAs($user)->postJson(route('settings.avatar'), $payload)->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->assertSame('storage/uploads/avatars/original.jpg', $user->fresh()->avatar);
        Storage::disk('public')->assertExists('uploads/avatars/original.jpg');
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }
}
