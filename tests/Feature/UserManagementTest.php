<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name'         => 'System Administrator',
            'username'     => 'admin',
            'phone_number' => '+639170000001',
            'role'         => 'administrator',
            'is_active'    => true,
        ]);

        $this->member = User::factory()->create([
            'name'         => 'Inventory Officer',
            'username'     => 'inventory_officer',
            'phone_number' => '+639170000002',
            'role'         => 'inventory_officer',
            'is_active'    => true,
        ]);
    }

    public function test_admin_can_view_user_management_page(): void
    {
        $response = $this->actingAs($this->admin)->get(route('users.index'));

        $response->assertOk();
        $response->assertSee('User Management');
        $response->assertSee('Add New User');
        $response->assertSee('name="first_name"', false);
        $response->assertSee('name="last_name"', false);
        $response->assertSee('name="username"', false);
        $response->assertSee('name="phone_number"', false);
        $response->assertSee(User::DEFAULT_TEMP_PASSWORD);
    }

    public function test_admin_can_create_new_user_with_standard_modal_fields(): void
    {
        $userData = [
            'first_name'   => 'Juan',
            'last_name'    => 'Dela Cruz',
            'username'     => 'jdelacruz',
            'phone_number' => '09171234001',
            'role'         => 'inventory_officer',
        ];

        $response = $this->actingAs($this->admin)->post(route('users.store'), $userData);

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'first_name'   => 'Juan',
            'last_name'    => 'Dela Cruz',
            'username'     => 'jdelacruz',
            'phone_number' => '+639171234001',
            'role'         => 'inventory_officer',
            'is_active'    => true,
        ]);

        $created = User::where('username', 'jdelacruz')->first();
        $this->assertEquals('Juan Dela Cruz', $created->name);
        $this->assertTrue(Hash::check(User::DEFAULT_TEMP_PASSWORD, $created->password));
    }

    public function test_user_creation_with_first_name_and_last_name_fallback(): void
    {
        $userData = [
            'first_name'   => 'Maria',
            'last_name'    => 'Santos',
            'username'     => 'msantos',
            'phone_number' => '09171234002',
            'role'         => 'maintenance_officer',
        ];

        $response = $this->actingAs($this->admin)->post(route('users.store'), $userData);

        $response->assertRedirect(route('users.index'));
        $user = User::where('phone_number', '+639171234002')->first();
        $this->assertNotNull($user);
        $this->assertEquals('Maria Santos', $user->name);
        $this->assertEquals('msantos', $user->username);
        $this->assertEquals('maintenance_officer', $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_user_creation_validation_errors(): void
    {
        $response = $this->actingAs($this->admin)->post(route('users.store'), [
            '_form'      => 'add_user',
            'first_name' => '',
            'last_name'  => '',
            'username'     => '',
            'phone_number' => '',
            'role'         => '',
        ]);

        $response->assertSessionHasErrors(['first_name', 'last_name', 'username', 'phone_number', 'role']);
    }

    public function test_admin_can_update_user(): void
    {
        $target = User::factory()->create([
            'name'         => 'Old Name',
            'username'     => 'olduser',
            'phone_number' => '+639171234003',
            'role'         => 'viewer',
        ]);

        $response = $this->actingAs($this->admin)->put(route('users.update', $target), [
            'first_name'   => 'Updated',
            'last_name'    => 'Name',
            'username'     => 'updateduser',
            'phone_number' => '09171234004',
            'role'         => 'inventory_officer',
        ]);

        $response->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', [
            'id'           => $target->id,
            'name'         => 'Updated Name',
            'username'     => 'updateduser',
            'phone_number' => '+639171234004',
            'role'         => 'inventory_officer',
        ]);
    }

    public function test_admin_can_toggle_account_active_status(): void
    {
        $target = User::factory()->create([
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->patch(route('users.toggle-active', $target));
        $response->assertRedirect(route('users.index'));
        $this->assertFalse($target->fresh()->is_active);

        $this->actingAs($this->admin)->patch(route('users.toggle-active', $target));
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_admin_can_reset_user_password(): void
    {
        $target = User::factory()->create([
            'password' => Hash::make('original_pass'),
        ]);

        $response = $this->actingAs($this->admin)->post(route('users.reset-password', $target));

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');
        $this->assertFalse(Hash::check('original_pass', $target->fresh()->password));
    }

    public function test_non_admin_cannot_access_user_management(): void
    {
        $response = $this->actingAs($this->member)->get(route('users.index'));
        $response->assertForbidden();

        $response = $this->actingAs($this->member)->post(route('users.store'), [
            'name'                  => 'Hacker',
            'username'              => 'hacker',
            'phone_number'          => '09179999999',
            'role'                  => 'administrator',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $response->assertForbidden();
    }

    public function test_admin_can_manage_locations(): void
    {
        // 1. Create Location
        $response = $this->actingAs($this->admin)->post(route('locations.store'), [
            'name'             => 'Purok 5 Coastal Warehouse',
            'type'             => 'depot',
            'address'          => 'Zone 5 Seaside Boulevard',
            'storage_capacity' => 120,
        ]);

        $response->assertRedirect(route('locations.index'));
        $this->assertDatabaseHas('locations', [
            'name'             => 'Purok 5 Coastal Warehouse',
            'type'             => 'depot',
            'storage_capacity' => 120,
        ]);

        $location = Location::where('name', 'Purok 5 Coastal Warehouse')->first();

        // 2. Update Location
        $response = $this->actingAs($this->admin)->put(route('locations.update', $location), [
            'name'             => 'Purok 5 Upgraded Warehouse',
            'type'             => 'storage',
            'address'          => 'Zone 5 Seaside Boulevard New Annex',
            'storage_capacity' => 250,
        ]);

        $response->assertRedirect(route('locations.index'));
        $this->assertDatabaseHas('locations', [
            'id'               => $location->id,
            'name'             => 'Purok 5 Upgraded Warehouse',
            'storage_capacity' => 250,
        ]);

        // 3. Delete Location
        $response = $this->actingAs($this->admin)->delete(route('locations.destroy', $location));
        $response->assertRedirect(route('locations.index'));
        $this->assertSoftDeleted('locations', ['id' => $location->id]);
    }

    public function test_cannot_delete_location_with_assigned_assets(): void
    {
        $location = Location::create([
            'name'             => 'Primary Storage Vault',
            'type'             => 'storage',
            'address'          => 'Main Depot Block',
            'storage_capacity' => 100,
        ]);

        $category = \App\Models\AssetCategory::firstOrCreate(
            ['name' => 'General Equipment'],
            ['description' => 'General assets for testing']
        );

        $asset = \App\Models\Asset::create([
            'name'             => 'Heavy Duty Generator',
            'code'             => 'GEN-LOC-TEST',
            'category_id'      => $category->id,
            'location_id'      => $location->id,
            'status'           => 'available',
            'condition'        => 'good',
            'acquisition_cost' => 50000,
            'purchase_date'    => now()->format('Y-m-d'),
        ]);

        $response = $this->actingAs($this->admin)->delete(route('locations.destroy', $location));
        $response->assertRedirect(route('locations.index'));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('locations', ['id' => $location->id]);
    }

    public function test_roles_page_renders_system_roles_cleanly(): void
    {
        $response = $this->actingAs($this->admin)->get(route('roles.index'));

        $response->assertOk();
        $response->assertSeeText('Role & Access Control');
        $response->assertSeeText('Admin');
        $response->assertSeeText('Inventory & Maintenance');
        $response->assertSeeText('Staff for Viewing');
        $response->assertSeeText('Role Permissions & Authority Matrix');
    }

    public function test_user_creation_auto_generates_username_when_omitted(): void
    {
        $userData = [
            'first_name'   => 'Ramon',
            'last_name'    => 'Magsaysay',
            'phone_number' => '09171234005',
            'role'         => 'viewer',
        ];

        $response = $this->actingAs($this->admin)->post(route('users.store'), $userData);

        $response->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', [
            'first_name'   => 'Ramon',
            'last_name'    => 'Magsaysay',
            'username'     => 'magsaysayramon',
            'phone_number' => '+639171234005',
            'role'         => 'viewer',
        ]);
    }

    public function test_user_creation_auto_resolves_conflict_when_same_username_already_exists(): void
    {
        // First user
        $user1 = [
            'first_name'   => 'Jose',
            'last_name'    => 'Rizal',
            'username'     => 'rizaljose',
            'phone_number' => '09171234006',
            'role'         => 'viewer',
        ];
        $this->actingAs($this->admin)->post(route('users.store'), $user1)->assertRedirect(route('users.index'));

        // Second user with same name / username
        $user2 = [
            'first_name'   => 'Jose',
            'last_name'    => 'Rizal',
            'username'     => 'rizaljose',
            'phone_number' => '09171234007',
            'role'         => 'viewer',
        ];
        $this->actingAs($this->admin)->post(route('users.store'), $user2)->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'username'     => 'rizaljose',
            'phone_number' => '+639171234006',
        ]);
        $this->assertDatabaseHas('users', [
            'username'     => 'rizaljose2',
            'phone_number' => '+639171234007',
        ]);

        // Third user with same name (omitted username)
        $user3 = [
            'first_name'   => 'Jose',
            'last_name'    => 'Rizal',
            'phone_number' => '09171234008',
            'role'         => 'viewer',
        ];
        $this->actingAs($this->admin)->post(route('users.store'), $user3)->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'username'     => 'rizaljose3',
            'phone_number' => '+639171234008',
        ]);
    }

    public function test_suggest_credentials_endpoint_returns_unique_credentials(): void
    {
        User::factory()->create([
            'username'     => 'guiandres',
            'phone_number' => '+639171234009',
        ]);

        $response = $this->actingAs($this->admin)->get(route('users.suggest-credentials', [
            'first_name' => 'Andres',
            'last_name'  => 'Gui',
        ]));

        $response->assertOk();
        $response->assertJson([
            'username'     => 'guiandres2',
            'has_conflict' => true,
        ]);
    }

    public function test_add_user_blocks_duplicate_full_name_and_duplicate_phone_and_uses_phone_as_username(): void
    {
        $first = $this->actingAs($this->admin)->post(route('users.store'), [
            '_form'        => 'add_user',
            'first_name'   => 'Elena',
            'last_name'    => 'Ramos',
            'phone_number' => '09171234567',
            'role'         => 'viewer',
        ]);
        $first->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'name'                 => 'Elena Ramos',
            'username'             => '09171234567',
            'phone_number'         => '+639171234567',
            'must_change_password' => true,
        ]);

        // Duplicate full name should be rejected
        $dupName = $this->actingAs($this->admin)->post(route('users.store'), [
            '_form'        => 'add_user',
            'first_name'   => 'Elena',
            'last_name'    => 'Ramos',
            'phone_number' => '09179999999',
            'role'         => 'viewer',
        ]);
        $dupName->assertSessionHasErrors(['first_name']);

        // Duplicate phone number (even in +63 format) should be rejected
        $dupPhone = $this->actingAs($this->admin)->post(route('users.store'), [
            '_form'        => 'add_user',
            'first_name'   => 'Clara',
            'last_name'    => 'Ramos',
            'username'     => '09171234568',
            'phone_number' => '+639171234567',
            'role'         => 'viewer',
        ]);
        $dupPhone->assertSessionHasErrors(['phone_number']);
    }

    public function test_users_index_displays_password_status_column(): void
    {
        User::factory()->create([
            'name'                 => 'Temp User',
            'must_change_password' => true,
        ]);
        User::factory()->create([
            'name'                 => 'Updated User',
            'must_change_password' => false,
        ]);

        $response = $this->actingAs($this->admin)->get(route('users.index'));
        $response->assertOk();
        $response->assertSee('Password Status');
        $response->assertSee('Not Yet Changed');
        $response->assertSee('Changed');
    }
}
