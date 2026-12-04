<?php

namespace Tests\Feature\Identity;

use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\AlamatPengguna;
use PHPUnit\Framework\Attributes\DataProvider;

class AddressBookTest extends IdentityTestCase
{
    private function payload(array $changes = []): array
    {
        return array_replace(['label' => 'Rumah', 'recipient_name' => 'Budi', 'recipient_phone' => '081234567890', 'street_address' => 'Jl. Sudirman No. 10', 'destination_area_name' => 'Bukit Raya, Pekanbaru', 'destination_area_id' => 'ID_PKU_04', 'postal_code' => '28288', 'notes' => 'Pagar putih', 'latitude' => 0.51234567, 'longitude' => 101.4456789, 'is_default' => false], $changes);
    }

    public function test_address_listing_is_empty_or_owned_and_places_default_before_newer_addresses(): void
    {
        $user = $this->identity();
        $other = $this->identity();
        $this->address($other, ['street_address' => 'Private Street']);
        $this->actingAs($user)->getJson(route('customer.addresses.index'))->assertOk()->assertJsonPath('success', true)->assertJsonCount(0, 'addresses');
        $default = $this->address($user);
        $newer = $this->address($user, ['label' => 'Kantor', 'is_default' => false]);
        $this->getJson(route('customer.addresses.index'))->assertOk()->assertJsonCount(2, 'addresses')
            ->assertJsonPath('addresses.0.id', $default->id)->assertJsonPath('addresses.1.id', $newer->id)->assertDontSee('Private Street');
    }

    public function test_first_address_is_forced_default_full_fields_round_trip_and_owner_cannot_be_forged(): void
    {
        $user = $this->identity(['address' => null]);
        $other = $this->identity();
        $customer = $this->customer($user);
        $response = $this->actingAs($user)->postJson(route('customer.addresses.store'), $this->payload(['user_id' => $other->user_id]))
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('address.is_default', true)->assertJsonPath('address.user_id', $user->user_id);
        $id = $response->json('address.id');
        $this->assertDatabaseHas('alamat_pengguna', ['id' => $id, 'postal_code' => '28288', 'notes' => 'Pagar putih', 'latitude' => 0.51234567, 'longitude' => 101.4456789]);
        $this->assertSame('Jl. Sudirman No. 10', $user->fresh()->address);
        $this->assertSame('Jl. Sudirman No. 10', $customer->fresh()->location);
        $this->putJson(route('customer.addresses.update', $id), $this->payload(['label' => 'Villa Utama', 'recipient_name' => 'Budi Updated', 'recipient_phone' => '081299990000', 'street_address' => 'Jl. Baru', 'notes' => 'Gerbang timur', 'latitude' => 0.509, 'longitude' => 101.455, 'is_default' => true]))
            ->assertOk()->assertJsonPath('address.label', 'Villa Utama')->assertJsonPath('address.notes', 'Gerbang timur');
        $this->assertDatabaseHas('alamat_pengguna', ['id' => $id, 'recipient_name' => 'Budi Updated', 'recipient_phone' => '081299990000', 'latitude' => 0.509, 'longitude' => 101.455]);
        $this->assertSame('Jl. Baru', $user->fresh()->address);
        $this->assertSame('Jl. Baru', $customer->fresh()->location);
    }

    public function test_default_changes_by_create_update_and_explicit_action_affect_only_owner_and_sync_profiles(): void
    {
        $user = $this->identity();
        $customer = $this->customer($user);
        $original = $this->address($user);
        $other = $this->identity();
        $otherDefault = $this->address($other);
        $created = $this->actingAs($user)->postJson(route('customer.addresses.store'), $this->payload(['street_address' => 'New Default', 'is_default' => true]))->assertOk()->json('address.id');
        $this->assertFalse($original->fresh()->is_default);
        $this->assertSame('New Default', $customer->fresh()->location);
        $this->putJson(route('customer.addresses.update', $original->id), $this->payload(['street_address' => 'Updated Default', 'is_default' => true]))->assertOk();
        $this->assertFalse(AlamatPengguna::findOrFail($created)->is_default);
        $this->postJson(route('customer.addresses.setDefault', $created))->assertOk()->assertJsonPath('address.is_default', true);
        $this->assertFalse($original->fresh()->is_default);
        $this->assertSame('New Default', $user->fresh()->address);
        $this->assertSame('New Default', $customer->fresh()->location);
        $this->assertTrue($otherDefault->fresh()->is_default);
        $this->assertSame(1, AlamatPengguna::where('user_id', $user->user_id)->where('is_default', true)->count());
    }

    public function test_nondefault_address_changes_do_not_replace_primary_profile_address(): void
    {
        $user = $this->identity(['address' => 'Primary']);
        $customer = $this->customer($user, ['location' => 'Primary']);
        $this->address($user, ['street_address' => 'Primary']);
        $id = $this->actingAs($user)->postJson(route('customer.addresses.store'), $this->payload())->assertOk()->assertJsonPath('address.is_default', false)->json('address.id');
        $this->putJson(route('customer.addresses.update', $id), $this->payload(['street_address' => 'Secondary Update']))->assertOk();
        $this->deleteJson(route('customer.addresses.destroy', $id))->assertOk();
        $this->assertSame('Primary', $user->fresh()->address);
        $this->assertSame('Primary', $customer->fresh()->location);
    }

    public function test_deleting_default_promotes_newest_remaining_address_and_synchronizes_both_profiles(): void
    {
        $user = $this->identity(['address' => 'Old Default']);
        $customer = $this->customer($user, ['location' => 'Old Default']);
        $default = $this->address($user, ['street_address' => 'Old Default']);
        $this->address($user, ['street_address' => 'Older Remaining', 'is_default' => false]);
        $newest = $this->address($user, ['street_address' => 'Newest Remaining', 'is_default' => false]);
        $this->actingAs($user)->deleteJson(route('customer.addresses.destroy', $default->id))->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('alamat_pengguna', ['id' => $default->id]);
        $this->assertTrue($newest->fresh()->is_default);
        $this->assertSame('Newest Remaining', $user->fresh()->address);
        $this->assertSame('Newest Remaining', $customer->fresh()->location);
    }

    public function test_deleting_last_default_clears_both_profiles(): void
    {
        $user = $this->identity(['address' => 'Last Street']);
        $customer = $this->customer($user, ['location' => 'Last Street']);
        $address = $this->address($user);
        $this->actingAs($user)->deleteJson(route('customer.addresses.destroy', $address->id))->assertOk();
        $this->assertNull($user->fresh()->address);
        $this->assertNull($customer->fresh()->location);
        $this->getJson(route('customer.addresses.index'))->assertOk()->assertJsonCount(0, 'addresses');
    }

    public static function inaccessibleAddresses(): array
    {
        return [['foreign', 'update'], ['foreign', 'delete'], ['foreign', 'default'], ['missing', 'update'], ['missing', 'delete'], ['missing', 'default']];
    }

    #[DataProvider('inaccessibleAddresses')]
    public function test_foreign_and_missing_address_mutations_return_not_found_without_changing_owner(string $resource, string $action): void
    {
        $owner = $this->identity(['address' => 'Owner Street']);
        $attacker = $this->identity(['address' => 'Attacker Street']);
        $address = $this->address($owner, ['street_address' => 'Owner Street']);
        $id = $resource === 'foreign' ? $address->id : 999999;
        $this->actingAs($attacker);
        $response = match ($action) {
            'update' => $this->putJson(route('customer.addresses.update', $id), $this->payload(['street_address' => 'Hacked'])),
            'delete' => $this->deleteJson(route('customer.addresses.destroy', $id)),
            'default' => $this->postJson(route('customer.addresses.setDefault', $id)),
        };
        $response->assertNotFound();
        $this->assertSame('Owner Street', $address->fresh()->street_address);
        $this->assertSame('Owner Street', $owner->fresh()->address);
        $this->assertSame('Attacker Street', $attacker->fresh()->address);
        $this->assertTrue($address->fresh()->is_default);
    }

    public static function invalidAddresses(): array
    {
        return [
            [['recipient_name' => null, 'recipient_phone' => null, 'street_address' => null], ['recipient_name', 'recipient_phone', 'street_address']],
            [['label' => str_repeat('a', 51)], ['label']],
            [['recipient_name' => str_repeat('a', 101)], ['recipient_name']],
            [['recipient_phone' => str_repeat('1', 26)], ['recipient_phone']],
            [['postal_code' => str_repeat('1', 11)], ['postal_code']],
            [['destination_area_id' => str_repeat('a', 101)], ['destination_area_id']],
            [['destination_area_name' => str_repeat('a', 151)], ['destination_area_name']],
            [['latitude' => 'north', 'longitude' => 'east'], ['latitude', 'longitude']],
            [['is_default' => 'yes'], ['is_default']],
            [['street_address' => [], 'notes' => []], ['street_address', 'notes']],
        ];
    }

    #[DataProvider('invalidAddresses')]
    public function test_invalid_create_and_update_leave_address_and_default_state_unchanged(array $changes, array $errors): void
    {
        $user = $this->identity(['address' => 'Original']);
        $address = $this->address($user, ['street_address' => 'Original']);
        $this->actingAs($user)->postJson(route('customer.addresses.store'), $this->payload($changes))->assertUnprocessable()->assertJsonValidationErrors($errors);
        $this->putJson(route('customer.addresses.update', $address->id), $this->payload($changes))->assertUnprocessable()->assertJsonValidationErrors($errors);
        $this->assertDatabaseCount('alamat_pengguna', 1);
        $this->assertSame('Original', $address->fresh()->street_address);
        $this->assertTrue($address->fresh()->is_default);
        $this->assertSame('Original', $user->fresh()->address);
    }

    public function test_address_field_maxima_are_accepted_and_notes_can_be_cleared_without_losing_default(): void
    {
        $user = $this->identity();
        $payload = $this->payload(['label' => str_repeat('a', 50), 'recipient_name' => str_repeat('b', 100), 'recipient_phone' => str_repeat('1', 25), 'postal_code' => str_repeat('2', 10), 'destination_area_id' => str_repeat('c', 100), 'destination_area_name' => str_repeat('d', 150)]);
        $id = $this->actingAs($user)->postJson(route('customer.addresses.store'), $payload)->assertOk()->json('address.id');
        unset($payload['is_default']);
        $this->putJson(route('customer.addresses.update', $id), array_replace($payload, ['notes' => null]))->assertOk()->assertJsonPath('address.notes', null)->assertJsonPath('address.is_default', true);
    }

    public function test_checkout_displays_only_owned_saved_addresses(): void
    {
        $user = $this->identity();
        $this->address($user, ['label' => 'Rumah Mewah', 'street_address' => 'Jl. Sudirman No. 88', 'postal_code' => '28288']);
        $this->address($this->identity(), ['street_address' => 'Private Address']);
        $this->actingAs($user)->get(route('checkout'))->assertOk()->assertSee('Rumah Mewah')->assertSee('Jl. Sudirman No. 88')->assertSee('28288')->assertDontSee('Private Address');
    }

    public function test_checkout_saves_requested_address_with_gps_and_persists_delivery_snapshot(): void
    {
        config(['services.biteship.api_key' => '']);
        $user = $this->identity(['address' => null]);
        $product = Produk::create(['product_name' => 'Bento Cake Matcha', 'price' => 50000, 'product_status' => '10', 'product_type' => 'showcase']);
        $payload = $this->payload();
        unset($payload['street_address'], $payload['label'], $payload['is_default']);
        $this->actingAs($user)->postJson(route('checkout.post'), array_replace($payload, ['items' => [['id' => $product->product_id, 'qty' => 1]], 'address' => 'Jl. Sudirman No. 10', 'address_label' => 'Rumah Mertua', 'payment_method' => 'COD', 'shipping_method' => 'Maxim', 'shipping_cost' => 15000, 'save_address' => true]))
            ->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('alamat_pengguna', ['user_id' => $user->user_id, 'label' => 'Rumah Mertua', 'recipient_name' => 'Budi', 'street_address' => 'Jl. Sudirman No. 10', 'postal_code' => '28288', 'latitude' => 0.51234567, 'longitude' => 101.4456789]);
        $order = Pesanan::sole();
        $this->assertSame('Budi', $order->customer_name);
        $this->assertSame('Jl. Sudirman No. 10 (Kode Pos: 28288)', $order->shipping_address);
        $this->assertStringContainsString('Pagar putih', $order->order_notes);
        $this->assertStringContainsString('https://maps.google.com/?q=0.51234567,101.4456789', $order->order_notes);
    }
}
