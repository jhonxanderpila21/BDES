<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $staff;
    private AssetCategory $category;
    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role'      => 'administrator',
            'is_active' => true,
        ]);

        $this->staff = User::factory()->create([
            'name'      => 'Staff Member Ana',
            'role'      => 'viewer',
            'is_active' => true,
        ]);

        $this->category = AssetCategory::create([
            'name'   => 'Rescue Operations',
            'status' => 'active',
        ]);

        $this->location = Location::create([
            'name'     => 'Depot Storage Bay 1',
            'capacity' => 100,
        ]);
    }

    public function test_asset_creation_and_update_generate_audit_logs(): void
    {
        $response = $this->actingAs($this->user)->post(route('assets.store'), [
            'name'             => 'High-Capacity Submersible Pump',
            'category_id'      => $this->category->id,
            'location_id'      => $this->location->id,
            'condition'        => 'excellent',
            'status'           => 'available',
            'acquisition_cost' => 45000.00,
        ]);
        $response->assertRedirect();

        $asset = Asset::where('name', 'High-Capacity Submersible Pump')->firstOrFail();

        $creationLog = AuditLog::where('auditable_type', Asset::class)
            ->where('auditable_id', $asset->id)
            ->where('event', 'created')
            ->first();

        $this->assertNotNull($creationLog);
        $this->assertEquals($this->user->id, $creationLog->user_id);

        // Update asset
        $this->actingAs($this->user)->put(route('assets.update', $asset), [
            'code'             => $asset->code,
            'name'             => 'High-Capacity Submersible Pump 3-Inch',
            'category_id'      => $this->category->id,
            'location_id'      => $this->location->id,
            'condition'        => 'good',
            'status'           => 'available',
            'acquisition_cost' => 45000.00,
        ]);

        $updateLog = AuditLog::where('auditable_type', Asset::class)
            ->where('auditable_id', $asset->id)
            ->where('event', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($updateLog);
        $this->assertEquals($this->user->id, $updateLog->user_id);
        $this->assertEquals('good', $updateLog->new_values['condition']);
    }

    public function test_deployment_and_return_generate_audit_logs(): void
    {
        $asset = Asset::create([
            'code'             => 'AST-RSC010',
            'name'             => 'Zodiac Inflatable Rescue Boat',
            'category_id'      => $this->category->id,
            'location_id'      => $this->location->id,
            'condition'        => 'excellent',
            'status'           => 'available',
            'acquisition_cost' => 120000.00,
        ]);

        // Deploy
        $this->actingAs($this->user)->post(route('deployment.store'), [
            'asset_id'           => $asset->id,
            'destination'        => 'Riverside Purok 4',
            'responsible_person' => 'Rescue Team Lead Garcia',
            'deployment_date'    => now()->toDateString(),
            'purpose'            => 'Preemptive flood evacuation',
        ]);

        $deployment = Deployment::where('asset_id', $asset->id)->firstOrFail();

        $deployLog = AuditLog::where('auditable_type', Deployment::class)
            ->where('auditable_id', $deployment->id)
            ->where('event', 'created')
            ->first();
        $this->assertNotNull($deployLog);

        // Return
        $this->actingAs($this->user)->post(route('deployment.return', $deployment), [
            'return_date' => now()->toDateString(),
            'condition'   => 'good',
            'status'      => 'received',
        ]);

        $returnLog = AuditLog::where('auditable_type', Asset::class)
            ->where('auditable_id', $asset->id)
            ->where('event', 'status_changed')
            ->first();
        $this->assertNotNull($returnLog);
    }

    public function test_maintenance_lifecycle_generates_audit_logs(): void
    {
        $asset = Asset::create([
            'code'             => 'AST-RSC020',
            'name'             => 'Chainsaw Stihl MS381',
            'category_id'      => $this->category->id,
            'location_id'      => $this->location->id,
            'condition'        => 'fair',
            'status'           => 'available',
            'acquisition_cost' => 32000.00,
        ]);

        $this->actingAs($this->user)->post(route('maintenance.store'), [
            'asset_id'   => $asset->id,
            'type'       => 'preventive',
            'priority'   => 'medium',
            'technician' => 'Brgy Mechanic Santos',
            'cost'       => 1500.00,
            'status'     => 'scheduled',
        ]);

        $maintenance = Maintenance::where('asset_id', $asset->id)->firstOrFail();

        $maintLog = AuditLog::where('auditable_type', Maintenance::class)
            ->where('auditable_id', $maintenance->id)
            ->where('event', 'created')
            ->first();
        $this->assertNotNull($maintLog);

        // Complete
        $this->actingAs($this->user)->post(route('maintenance.complete', $maintenance), [
            'cost'       => 1850.00,
            'parts_used' => 'Replaced spark plug & drive sprocket',
        ]);

        $completeLog = AuditLog::where('auditable_type', Maintenance::class)
            ->where('auditable_id', $maintenance->id)
            ->where('event', 'status_changed')
            ->first();
        $this->assertNotNull($completeLog);
    }

    public function test_asset_history_index_and_export_functionality(): void
    {
        // Seed an audit log
        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'created',
            'auditable_type' => Asset::class,
            'auditable_id'   => 1,
            'description'    => 'Initial test audit trail entry for export.',
            'ip_address'     => '127.0.0.1',
        ]);

        $indexResponse = $this->actingAs($this->user)->get(route('asset-history.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Initial test audit trail entry for export.');

        $exportResponse = $this->actingAs($this->user)->get(route('asset-history.export'));
        $exportResponse->assertOk();
        $this->assertEquals('text/csv; charset=UTF-8', $exportResponse->headers->get('content-type'));
    }

    public function test_staff_and_maintenance_personnel_see_only_equipment_activities_while_admin_has_full_access(): void
    {
        $officer = User::factory()->create([
            'name'      => 'Officer Juan',
            'role'      => 'inventory_officer',
            'is_active' => true,
        ]);

        // Restricted logs (User, Archive, Restore, Financial, System Admin)
        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'updated',
            'auditable_type' => Asset::class,
            'auditable_id'   => 1,
            'description'    => 'Admin confidential system configuration update.',
            'ip_address'     => '127.0.0.1',
        ]);

        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'archived',
            'auditable_type' => User::class,
            'auditable_id'   => $this->staff->id,
            'description'    => 'User [staff_ana] archived. Reason: Administrative deactivation.',
            'ip_address'     => '127.0.0.1',
        ]);

        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'restored',
            'auditable_type' => Asset::class,
            'auditable_id'   => 1,
            'description'    => 'Asset [AST-001] restored from archives to active module.',
            'ip_address'     => '127.0.0.1',
        ]);

        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'updated',
            'auditable_type' => Asset::class,
            'auditable_id'   => 1,
            'description'    => 'Updated asset salvage value and depreciation lifespan.',
            'new_values'     => ['salvage_value' => 5000, 'useful_life_years' => 10],
            'ip_address'     => '127.0.0.1',
        ]);

        // Permitted equipment operational logs (recorded by both Admin and Officer)
        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'deployed',
            'auditable_type' => Deployment::class,
            'auditable_id'   => 10,
            'description'    => 'Equipment rescue boat deployed to Evacuation Center.',
            'ip_address'     => '127.0.0.1',
        ]);

        AuditLog::create([
            'user_id'        => $officer->id,
            'event'          => 'created',
            'auditable_type' => Asset::class,
            'auditable_id'   => 2,
            'description'    => 'Officer Juan registered new field equipment.',
            'ip_address'     => '127.0.0.1',
        ]);

        // 1. Maintenance/Inventory Personnel sees permitted equipment logs (from any actor) on Full History & Dashboard, NOT restricted logs
        foreach ([route('asset-history.index'), route('dashboard')] as $url) {
            $officerRes = $this->actingAs($officer)->get($url);
            $officerRes->assertOk();
            $officerRes->assertSee('Officer Juan registered new field equipment.');
            $officerRes->assertSee('Equipment rescue boat deployed to Evacuation Center.');
            $officerRes->assertDontSee('Admin confidential system configuration update.');
            $officerRes->assertDontSee('User [staff_ana] archived.');
            $officerRes->assertDontSee('restored from archives to active module.');
            $officerRes->assertDontSee('Updated asset salvage value and depreciation lifespan.');
        }

        // 2. Barangay Staff sees permitted equipment logs on Full History & Dashboard, NOT restricted logs
        foreach ([route('asset-history.index'), route('dashboard')] as $url) {
            $staffRes = $this->actingAs($this->staff)->get($url);
            $staffRes->assertOk();
            $staffRes->assertSee('Officer Juan registered new field equipment.');
            $staffRes->assertSee('Equipment rescue boat deployed to Evacuation Center.');
            $staffRes->assertDontSee('Admin confidential system configuration update.');
            $staffRes->assertDontSee('User [staff_ana] archived.');
            $staffRes->assertDontSee('restored from archives to active module.');
            $staffRes->assertDontSee('Updated asset salvage value and depreciation lifespan.');
        }

        // 3. Non-admin cannot bypass restrictions via query parameters (?event=archived or ?auditable_type=User)
        $bypassAttempt = $this->actingAs($officer)->get(route('asset-history.index', ['event' => 'archived', 'auditable_type' => 'User']));
        $bypassAttempt->assertOk();
        $bypassAttempt->assertDontSee('User [staff_ana] archived.');

        // 4. Administrator retains access to complete audit history on both Full History & Dashboard
        $adminResponse = $this->actingAs($this->user)->get(route('asset-history.index'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('Officer Juan registered new field equipment.');
        $adminResponse->assertSee('Equipment rescue boat deployed to Evacuation Center.');
        $adminResponse->assertSee('Admin confidential system configuration update.');
        $adminResponse->assertSee('User [staff_ana] archived.');
        $adminResponse->assertSee('restored from archives to active module.');
        $adminResponse->assertSee('Updated asset salvage value and depreciation lifespan.');
    }

    public function test_asset_show_scopes_audit_logs_to_account_for_non_admin(): void
    {
        $officer = User::factory()->create([
            'role'      => 'inventory_officer',
            'is_active' => true,
        ]);

        $asset = Asset::create([
            'name'             => 'Rescue Raft Alpha',
            'code'             => 'RRF-001',
            'category_id'      => $this->category->id,
            'location_id'      => $this->location->id,
            'condition'        => 'good',
            'status'           => 'available',
            'acquisition_cost' => 25000,
        ]);

        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'created',
            'auditable_type' => Asset::class,
            'auditable_id'   => $asset->id,
            'description'    => 'Admin created this asset.',
            'ip_address'     => '127.0.0.1',
        ]);

        AuditLog::create([
            'user_id'        => $officer->id,
            'event'          => 'updated',
            'auditable_type' => Asset::class,
            'auditable_id'   => $asset->id,
            'description'    => 'Officer Juan inspected this asset.',
            'ip_address'     => '127.0.0.1',
        ]);

        // Non-admin sees only their own log on the asset
        $officerShow = $this->actingAs($officer)->get(route('assets.show', $asset));
        $officerShow->assertOk();
        $officerShow->assertSee('Officer Juan inspected this asset.');
        $officerShow->assertDontSee('Admin created this asset.');

        // Admin sees both logs
        $adminShow = $this->actingAs($this->user)->get(route('assets.show', $asset));
        $adminShow->assertOk();
        $adminShow->assertSee('Officer Juan inspected this asset.');
        $adminShow->assertSee('Admin created this asset.');
    }

    public function test_staff_can_view_audit_events_from_all_users_with_full_details_and_read_only_badge(): void
    {
        $officer = User::factory()->create([
            'name'      => 'Officer Marco',
            'role'      => 'inventory_officer',
            'is_active' => true,
        ]);

        $otherStaff = User::factory()->create([
            'name'      => 'Staff Elena',
            'role'      => 'viewer',
            'is_active' => true,
        ]);

        // Audit log 1: Created by Admin
        $adminLog = AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'created',
            'auditable_type' => Asset::class,
            'auditable_id'   => 101,
            'description'    => 'Administrator registered emergency generator #101.',
            'created_at'     => now(),
            'ip_address'     => '127.0.0.1',
        ]);

        // Audit log 2: Created by Inventory Officer
        $officerLog = AuditLog::create([
            'user_id'        => $officer->id,
            'event'          => 'status_changed',
            'auditable_type' => Asset::class,
            'auditable_id'   => 102,
            'description'    => 'Officer Marco changed status of water pump #102 to deployed.',
            'created_at'     => now(),
            'ip_address'     => '127.0.0.1',
        ]);

        // Audit log 3: Created by Other Staff
        $staffLog = AuditLog::create([
            'user_id'        => $otherStaff->id,
            'event'          => 'updated',
            'auditable_type' => Asset::class,
            'auditable_id'   => 103,
            'description'    => 'Staff Elena verified serial tag for rescue boat #103.',
            'created_at'     => now(),
            'ip_address'     => '127.0.0.1',
        ]);

        $response = $this->actingAs($this->staff)->get(route('asset-history.index'));
        $response->assertOk();

        // 1. Staff can view audit records from all users (Admin, Officer, Staff)
        $response->assertSee('Administrator registered emergency generator #101.');
        $response->assertSee('Officer Marco changed status of water pump #102 to deployed.');
        $response->assertSee('Staff Elena verified serial tag for rescue boat #103.');

        // 2. Details: Timestamp, Actor/User, Action Event, Target Entity, Description
        $response->assertSee($adminLog->created_at->format('Y-m-d H:i:s'));
        $response->assertSee($this->user->name);
        $response->assertSee('CREATED');
        $response->assertSee('Asset');
        $response->assertSee('STATUS CHANGED');
        $response->assertSee($officer->name);
        $response->assertSee($otherStaff->name);

        // 3. UI badges & operational scope subtitle
        $response->assertSee('Read-Only Staff Access');
        $response->assertSee('Equipment Operational Activities');
        $response->assertDontSee('Account-Specific Access');
        $response->assertDontSee('(My Account)');
    }

    public function test_staff_sees_system_wide_summary_cards_reflecting_visible_records(): void
    {
        $officer = User::factory()->create([
            'role'      => 'inventory_officer',
            'is_active' => true,
        ]);

        // Create 2 logs today, 1 status change
        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'created',
            'auditable_type' => Asset::class,
            'auditable_id'   => 1,
            'description'    => 'Admin created record.',
            'created_at'     => now(),
            'ip_address'     => '127.0.0.1',
        ]);

        AuditLog::create([
            'user_id'        => $officer->id,
            'event'          => 'status_changed',
            'auditable_type' => Asset::class,
            'auditable_id'   => 2,
            'description'    => 'Officer transitioned status.',
            'created_at'     => now(),
            'ip_address'     => '127.0.0.1',
        ]);

        $response = $this->actingAs($this->staff)->get(route('asset-history.index'));
        $response->assertOk();

        // Metric cards should reflect full system metrics for staff
        $response->assertSee('Total Audit Events');
        $response->assertDontSee('My Audit Events');
        $response->assertSee('Logged Today');
        $response->assertSee('Status Transitions');
        $response->assertSee('Active Actors');
        $response->assertDontSee('Account Role');
    }

    public function test_staff_can_search_and_use_all_filters(): void
    {
        $officer = User::factory()->create([
            'name'      => 'Officer Marco',
            'role'      => 'inventory_officer',
            'is_active' => true,
        ]);

        $log1 = AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'created',
            'auditable_type' => Asset::class,
            'auditable_id'   => 10,
            'description'    => 'Chainsaw inspection unit initialized.',
            'created_at'     => now()->subDays(5),
            'ip_address'     => '127.0.0.1',
        ]);

        $log2 = AuditLog::create([
            'user_id'        => $officer->id,
            'event'          => 'status_changed',
            'auditable_type' => Asset::class,
            'auditable_id'   => 20,
            'description'    => 'Generator fuel level validated.',
            'created_at'     => now(),
            'ip_address'     => '127.0.0.1',
        ]);

        // 1. Keyword Search
        $searchResponse = $this->actingAs($this->staff)->get(route('asset-history.index', ['search' => 'Chainsaw']));
        $searchResponse->assertOk();
        $searchResponse->assertSee('Chainsaw inspection unit initialized.');
        $searchResponse->assertDontSee('Generator fuel level validated.');

        // 2. Event Type Filter
        $eventResponse = $this->actingAs($this->staff)->get(route('asset-history.index', ['event' => 'status_changed']));
        $eventResponse->assertOk();
        $eventResponse->assertSee('Generator fuel level validated.');
        $eventResponse->assertDontSee('Chainsaw inspection unit initialized.');

        // 3. Actor / User Filter
        $userResponse = $this->actingAs($this->staff)->get(route('asset-history.index', ['user_id' => $officer->id]));
        $userResponse->assertOk();
        $userResponse->assertSee('Generator fuel level validated.');
        $userResponse->assertDontSee('Chainsaw inspection unit initialized.');

        // 4. Date Range Filter
        $dateResponse = $this->actingAs($this->staff)->get(route('asset-history.index', [
            'date_from' => now()->toDateString(),
            'date_to'   => now()->toDateString(),
        ]));
        $dateResponse->assertOk();
        $dateResponse->assertSee('Generator fuel level validated.');
        $dateResponse->assertDontSee('Chainsaw inspection unit initialized.');
    }

    public function test_staff_cannot_export_audit_log_and_export_button_is_hidden(): void
    {
        // 1. In UI, Staff does not see "Export Audit Log"
        $staffIndexResponse = $this->actingAs($this->staff)->get(route('asset-history.index'));
        $staffIndexResponse->assertOk();
        $staffIndexResponse->assertDontSee('Export Audit Log');

        // 2. Direct backend access to export route is forbidden (403) for Staff
        $staffExportResponse = $this->actingAs($this->staff)->get(route('asset-history.export'));
        $staffExportResponse->assertForbidden();

        // 3. Admin can see button and can export
        $adminIndexResponse = $this->actingAs($this->user)->get(route('asset-history.index'));
        $adminIndexResponse->assertOk();
        $adminIndexResponse->assertSee('Export Audit Log');

        $adminExportResponse = $this->actingAs($this->user)->get(route('asset-history.export'));
        $adminExportResponse->assertOk();
        $this->assertEquals('text/csv; charset=UTF-8', $adminExportResponse->headers->get('content-type'));
    }

    public function test_asset_history_renders_nested_array_audit_values_without_error(): void
    {
        AuditLog::create([
            'user_id'        => $this->user->id,
            'event'          => 'updated',
            'auditable_type' => Asset::class,
            'auditable_id'   => Asset::first()?->id ?? 1,
            'description'    => 'Updated nested metadata on asset.',
            'old_values'     => ['metadata' => ['tags' => ['rescue', 'boat'], 'count' => 1]],
            'new_values'     => ['metadata' => ['tags' => ['rescue', 'marine'], 'count' => 2]],
        ]);

        $response = $this->actingAs($this->user)->get(route('asset-history.index'));
        $response->assertOk();
        $response->assertSee('Updated nested metadata on asset.');
    }
}

