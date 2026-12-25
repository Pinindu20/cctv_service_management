<?php

namespace Tests\Feature;

use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\Material;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\AppointmentSchedulingService;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintService;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\MaterialSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MaterialCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            GeoLocationSeeder::class,
            TechnicianPositionSeeder::class,
            ComplaintLookupSeeder::class,
            MaterialSeeder::class,
        ]);
    }

    public function test_admin_can_crud_materials_and_non_admin_is_forbidden(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $customer = User::factory()->withRole(UserRole::Customer)->create();
        $technician = User::factory()->withRole(UserRole::Technician)->create();

        $this->actingAs($customer)->get(route('admin.materials.index'))->assertForbidden();
        $this->actingAs($technician)->get(route('admin.materials.index'))->assertForbidden();

        // Admin views Materials page & creates a new material
        $this->actingAs($admin)
            ->get(route('admin.materials.index'))
            ->assertOk()
            ->assertSee('Add Material')
            ->assertSee('Cat6 Outdoor UTP Cable');

        $this->actingAs($admin)
            ->post(route('admin.materials.store'), [
                'name' => 'Fiber SFP Module 1G',
                'part_code' => 'SFP-1G-SM',
                'default_unit' => 'pcs',
                'default_unit_cost' => '4500.00',
                'description' => 'Single-mode 1Gbps SFP transceiver.',
            ])
            ->assertRedirect();

        $material = Material::query()->where('name', 'Fiber SFP Module 1G')->firstOrFail();
        $this->assertSame('SFP-1G-SM', $material->part_code);
        $this->assertTrue($material->is_active);

        // Update material
        $this->actingAs($admin)
            ->put(route('admin.materials.update', $material), [
                'name' => 'Fiber SFP Module 1.25G',
                'part_code' => 'SFP-125G-SM',
                'default_unit' => 'pcs',
                'default_unit_cost' => '4900.00',
            ])
            ->assertRedirect();

        $this->assertSame('Fiber SFP Module 1.25G', $material->fresh()->name);

        // Toggle active
        $this->actingAs($admin)->patch(route('admin.materials.toggle', $material))->assertRedirect();
        $this->assertFalse($material->fresh()->is_active);
        $this->actingAs($admin)->patch(route('admin.materials.toggle', $material))->assertRedirect();
        $this->assertTrue($material->fresh()->is_active);

        // Delete unused material
        $this->actingAs($admin)->delete(route('admin.materials.destroy', $material))->assertRedirect();
        $this->assertDatabaseMissing('materials', ['id' => $material->id]);
    }

    public function test_technician_job_execution_uses_materials_dropdown_and_can_add_new_catalog_material(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'HQ Branch',
            'address_line_1' => '10 Galle Rd',
        ]);

        $techUser = User::factory()->withRole(UserRole::Technician)->create();
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000001',
            'nic' => '199112345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now(),
            'is_available_for_dispatch' => true,
        ]);

        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Camera feed drop',
            'description' => 'Outer gate camera drops intermittently.',
        ]);

        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);
        $visit = app(AppointmentSchedulingService::class)->adminScheduleAppointment($complaint->fresh(), $technician->id, $admin, [
            'appointment_date' => now($tz)->addDay()->toDateString(),
            'start_time' => '10:00',
            'end_time' => '12:00',
        ]);

        /** @var ServiceVisit $visit */
        $catalogItem = Material::query()->where('name', 'Cat6 Outdoor UTP Cable')->firstOrFail();

        // Technician visit page renders materials dropdown populated from materials table
        $this->actingAs($techUser)
            ->get(route('technician.visits.show', $visit))
            ->assertOk()
            ->assertSee('name="material_id"', false)
            ->assertSee('Cat6 Outdoor UTP Cable')
            ->assertSee('+ Add New Material');

        // 1. Add material by selecting from dropdown (material_id) with edited unit_cost -> saves into both service_report_materials and complaint_materials
        $this->actingAs($techUser)
            ->post(route('technician.visits.materials.store', $visit), [
                'material_id' => $catalogItem->id,
                'quantity' => 15,
                'unit' => 'meters',
                'unit_cost' => 210.50,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('service_report_materials', [
            'service_visit_id' => $visit->id,
            'material_id' => $catalogItem->id,
            'material_name' => 'Cat6 Outdoor UTP Cable',
            'part_code' => 'CAB-CAT6-OUT',
            'unit_cost' => 210.50,
        ]);

        $this->assertDatabaseHas('complaint_materials', [
            'complaint_id' => $complaint->id,
            'service_visit_id' => $visit->id,
            'material_id' => $catalogItem->id,
            'material_name' => 'Cat6 Outdoor UTP Cable',
            'unit_cost' => 210.50,
            'total_cost' => 3157.50,
        ]);

        // 2. Add new material inline with save_to_catalog=1 -> inserts into materials table & visit log
        $this->actingAs($techUser)
            ->post(route('technician.visits.materials.store', $visit), [
                'material_name' => 'Weatherproof Surge Protector',
                'save_to_catalog' => 1,
                'part_code' => 'SRG-WP-01',
                'quantity' => 1,
                'unit' => 'pcs',
                'unit_cost' => 1800,
            ])
            ->assertRedirect();

        $newCatalog = Material::query()->where('name', 'Weatherproof Surge Protector')->firstOrFail();
        $this->assertDatabaseHas('service_report_materials', [
            'service_visit_id' => $visit->id,
            'material_id' => $newCatalog->id,
            'material_name' => 'Weatherproof Surge Protector',
        ]);
        $this->assertDatabaseHas('complaint_materials', [
            'complaint_id' => $complaint->id,
            'service_visit_id' => $visit->id,
            'material_id' => $newCatalog->id,
            'material_name' => 'Weatherproof Surge Protector',
            'unit_cost' => 1800,
            'total_cost' => 1800,
        ]);

        // 3. Admin cannot delete a material that is referenced in service_report_materials
        $this->actingAs($admin)
            ->delete(route('admin.materials.destroy', $catalogItem))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('materials', ['id' => $catalogItem->id]);

        // 4. API v1 endpoints for mobile app
        Sanctum::actingAs($techUser);
        $this->getJson('/api/v1/materials')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Cat6 Outdoor UTP Cable'])
            ->assertJsonFragment(['name' => 'Weatherproof Surge Protector']);

        $createdRes = $this->postJson('/api/v1/technician/materials', [
            'name' => 'Cat6 Keystone Jack',
            'part_code' => 'CON-KS-C6',
            'default_unit' => 'pcs',
            'default_unit_cost' => 290,
        ])->assertCreated();

        $keystoneId = (int) $createdRes->json('data.id');
        $this->assertDatabaseHas('materials', ['id' => $keystoneId, 'name' => 'Cat6 Keystone Jack']);

        $this->postJson("/api/v1/technician/visits/{$visit->id}/materials", [
            'material_id' => $keystoneId,
            'quantity' => 4,
            'unit' => 'pcs',
            'unit_cost' => 310,
        ])->assertCreated()
            ->assertJsonPath('data.material_id', $keystoneId)
            ->assertJsonPath('data.material_name', 'Cat6 Keystone Jack');

        $this->assertDatabaseHas('complaint_materials', [
            'complaint_id' => $complaint->id,
            'material_id' => $keystoneId,
            'quantity' => 4,
            'unit_cost' => 310,
            'total_cost' => 1240,
        ]);

        // 5. Validation requires default_unit_cost and unit_cost
        $this->actingAs($admin)
            ->post(route('admin.materials.store'), [
                'name' => 'Missing Cost Material',
                'default_unit' => 'pcs',
            ])
            ->assertSessionHasErrors('default_unit_cost');

        Sanctum::actingAs($techUser);
        $this->postJson('/api/v1/technician/materials', [
            'name' => 'API Missing Cost',
            'default_unit' => 'pcs',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('default_unit_cost');

        $this->postJson("/api/v1/technician/visits/{$visit->id}/materials", [
            'material_id' => $keystoneId,
            'quantity' => 2,
            'unit' => 'pcs',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('unit_cost');

        // 6. Admin Equipment & Assets uses Material Type dropdown populated from materials table
        $this->actingAs($admin)
            ->get(route('admin.assets.create'))
            ->assertOk()
            ->assertSee('Material Type')
            ->assertSee('Cat6 Outdoor UTP Cable')
            ->assertDontSee('Equipment Type');

        $this->actingAs($admin)
            ->get(route('admin.assets.index'))
            ->assertOk()
            ->assertSee('Material Type')
            ->assertSee('Cat6 Outdoor UTP Cable')
            ->assertDontSee('Equipment Type');
    }

    public function test_approved_technician_can_operate_full_materials_module_via_web_and_api(): void
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $techUser = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true]);
        Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000801',
            'nic' => '199312345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now(),
            'is_available_for_dispatch' => true,
        ]);

        // Technician sidebar shows Materials link
        $this->actingAs($techUser)
            ->get(route('technician.dashboard'))
            ->assertOk()
            ->assertSee(route('technician.materials.index'));

        // Technician Web CRUD
        $this->actingAs($techUser)
            ->get(route('technician.materials.index'))
            ->assertOk()
            ->assertSee('Cat6 Outdoor UTP Cable');

        $this->actingAs($techUser)
            ->post(route('technician.materials.store'), [
                'name' => 'RJ45 Shielded Connector',
                'part_code' => 'CON-RJ45-SH',
                'default_unit' => 'pcs',
                'default_unit_cost' => '180.00',
                'description' => 'Shielded Cat6 plug',
            ])
            ->assertRedirect();

        $material = Material::query()->where('name', 'RJ45 Shielded Connector')->firstOrFail();

        $this->actingAs($techUser)
            ->put(route('technician.materials.update', $material), [
                'name' => 'RJ45 Shielded Connector Pro',
                'part_code' => 'CON-RJ45-PRO',
                'default_unit' => 'pcs',
                'default_unit_cost' => '220.00',
            ])
            ->assertRedirect();
        $this->assertSame('RJ45 Shielded Connector Pro', $material->fresh()->name);

        $this->actingAs($techUser)->patch(route('technician.materials.toggle', $material))->assertRedirect();
        $this->assertFalse($material->fresh()->is_active);
        $this->actingAs($techUser)->patch(route('technician.materials.toggle', $material))->assertRedirect();
        $this->assertTrue($material->fresh()->is_active);

        $this->actingAs($techUser)->delete(route('technician.materials.destroy', $material))->assertRedirect();
        $this->assertDatabaseMissing('materials', ['id' => $material->id]);

        // API v1 full flow
        $this->app['auth']->forgetGuards();
        $techToken = $techUser->createToken('tech-mat')->plainTextToken;

        $this->withToken($techToken)
            ->getJson('/api/v1/technician/materials?status=active')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Cat6 Outdoor UTP Cable']);

        $created = $this->withToken($techToken)
            ->postJson('/api/v1/technician/materials', [
                'name' => 'PoE Splitter 12V',
                'part_code' => 'POE-SPL-12',
                'default_unit' => 'pcs',
                'default_unit_cost' => 1450.00,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true);

        $id = (int) $created->json('data.id');

        $this->withToken($techToken)
            ->putJson("/api/v1/technician/materials/{$id}", [
                'name' => 'PoE Splitter 12V Gigabit',
                'part_code' => 'POE-SPL-12G',
                'default_unit' => 'pcs',
                'default_unit_cost' => 1850.00,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'PoE Splitter 12V Gigabit');

        $this->withToken($techToken)
            ->patchJson("/api/v1/technician/materials/{$id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->withToken($techToken)
            ->deleteJson("/api/v1/technician/materials/{$id}")
            ->assertOk();

        $this->assertDatabaseMissing('materials', ['id' => $id]);
    }

    public function test_pending_technician_and_customer_cannot_manage_materials(): void
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $pendingTech = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true]);
        Technician::query()->create([
            'user_id' => $pendingTech->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000899',
            'nic' => '199412345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Pending,
            'is_available_for_dispatch' => false,
        ]);

        $customer = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true]);

        // Pending technician blocked on web & API
        $this->actingAs($pendingTech)->get(route('technician.materials.index'))->assertRedirect();
        $this->app['auth']->forgetGuards();
        $pendingToken = $pendingTech->createToken('pending-mat')->plainTextToken;
        $this->withToken($pendingToken)
            ->getJson('/api/v1/technician/materials')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'TECHNICIAN_NOT_APPROVED');

        // Customer blocked on web & API
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer)->get(route('technician.materials.index'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $custToken = $customer->createToken('cust-mat')->plainTextToken;
        $this->withToken($custToken)
            ->getJson('/api/v1/technician/materials')
            ->assertForbidden();
    }
}
