<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintAssignment;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianLeave;
use App\Models\TechnicianLocationSession;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\TechnicianAvailabilityService;
use App\Services\TechnicianServiceAreaService;
use Carbon\Carbon;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TechnicianManagementTest extends TestCase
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
        ]);
    }

    public function test_admin_can_manage_technician_positions(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->assertDatabaseHas('technician_positions', ['name' => 'CCTV Technician']);
        $this->assertDatabaseHas('technician_positions', ['name' => 'Network Technician']);
        $this->assertDatabaseHas('technician_positions', ['name' => 'Senior CCTV Technician']);
        $this->assertDatabaseHas('technician_positions', ['name' => 'Fiber Optic Technician']);
        $this->assertDatabaseHas('technician_positions', ['name' => 'Network Engineer']);
        $this->assertDatabaseHas('technician_positions', ['name' => 'Technical Supervisor']);

        $this->actingAs($admin)->post(route('admin.positions.store'), [
            'name' => 'Access Control Specialist',
            'code' => 'ACS_SPEC',
            'level' => 3,
            'description' => 'Biometrics and smart locks.',
        ])->assertRedirect();

        $position = TechnicianPosition::query()->where('code', 'ACS_SPEC')->firstOrFail();
        $this->assertTrue($position->is_active);

        $this->actingAs($admin)->put(route('admin.positions.update', $position), [
            'name' => 'Senior Access Specialist',
            'code' => 'ACS_SPEC',
            'level' => 4,
            'description' => 'Updated scope.',
        ])->assertRedirect();

        $this->assertSame('Senior Access Specialist', $position->fresh()->name);

        $this->actingAs($admin)->patch(route('admin.positions.toggle', $position))->assertRedirect();
        $this->assertFalse($position->fresh()->is_active);
    }

    public function test_admin_can_create_edit_suspend_reactivate_and_view_technician_with_tracking_and_stats(): void
    {
        Storage::fake('public');

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $avatar = UploadedFile::fake()->create('avatar.jpg', 100, 'image/jpeg');

        $this->actingAs($admin)->post(route('admin.technicians.store'), [
            'name' => 'Kasun Technician',
            'email' => 'kasun.tech@example.com',
            'nic' => '199312345678',
            'phone' => '0771239988',
            'address' => '15 Station Rd, Colombo',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'registration_number' => 'REG-7788',
            'position_id' => $position->id,
            'avatar' => $avatar,
            'password' => 'TechPass123',
            'password_confirmation' => 'TechPass123',
            'approve_immediately' => true,
            'mark_email_verified' => true,
            'is_active' => true,
        ])->assertRedirect();

        $technician = Technician::query()->firstOrFail();
        $this->assertSame('TECH-000001', $technician->employee_code);
        $this->assertSame(TechnicianApprovalStatus::Approved, $technician->approval_status);
        $this->assertNotNull($technician->user->avatar_path);
        Storage::disk('public')->assertExists($technician->user->avatar_path);

        // Update technician details
        $this->actingAs($admin)->put(route('admin.technicians.update', $technician), [
            'name' => 'Kasun Silva',
            'email' => 'kasun.tech@example.com',
            'nic' => '199312345678',
            'phone' => '0771239988',
            'address' => '22 Station Rd, Colombo',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'registration_number' => 'REG-7799',
            'position_id' => $position->id,
            'is_available_for_dispatch' => true,
        ])->assertRedirect(route('admin.technicians.show', $technician));

        $this->assertSame('Kasun Silva', $technician->user->fresh()->name);

        // Create complaint assignment, completed visit, and active tracking session
        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Client Site',
            'address_line_1' => '10 Main St',
        ]);
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $complaint = Complaint::query()->create([
            'complaint_number' => 'CMP-2026-000011',
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'reported_by_user_id' => $customerUser->id,
            'title' => 'Switch Offline',
            'description' => 'No PoE power',
            'current_status' => ComplaintStatus::Assigned,
        ]);

        ComplaintAssignment::query()->create([
            'complaint_id' => $complaint->id,
            'technician_id' => $technician->id,
            'assigned_by_user_id' => $admin->id,
            'is_active' => true,
            'assigned_at' => now(),
        ]);

        $visit = ServiceVisit::query()->create([
            'visit_number' => 'VST-2026-000011',
            'visit_type' => 'complaint',
            'complaint_id' => $complaint->id,
            'worksite_id' => $worksite->id,
            'technician_id' => $technician->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now()->subHours(2),
            'scheduled_end_at' => now()->subHour(),
            'status' => ServiceVisitStatus::Completed,
            'completed_at' => now()->subHour(),
        ]);

        ServiceReport::query()->create([
            'report_number' => 'SR-2026-000011',
            'service_visit_id' => $visit->id,
            'technician_id' => $technician->id,
            'technician_name_snapshot' => 'Kasun Silva',
            'work_performed' => 'Replaced PoE injector',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now()->subHour(),
        ]);

        TechnicianLocationSession::query()->create([
            'technician_id' => $technician->id,
            'session_type' => 'shift',
            'status' => 'active',
            'started_at' => now()->subMinutes(20),
        ]);
        $technician->update([
            'last_latitude' => 6.9270790,
            'last_longitude' => 79.8612440,
            'last_location_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.technicians.show', $technician))
            ->assertOk()
            ->assertSee('Tracking Session Active')
            ->assertSee('6.9270790')
            ->assertSee('CMP-2026-000011')
            ->assertSee('VST-2026-000011');

        // Suspend & reactivate technician
        $token = $technician->user->createToken('tech-app')->plainTextToken;

        $this->actingAs($admin)->patch(route('admin.technicians.suspend', $technician))->assertRedirect();
        $this->assertFalse($technician->user->fresh()->is_active);
        $this->assertFalse($technician->fresh()->is_available_for_dispatch);
        $this->assertCount(0, $technician->user->tokens()->get());

        $this->actingAs($admin)->patch(route('admin.technicians.reactivate', $technician))->assertRedirect();
        $this->assertTrue($technician->user->fresh()->is_active);
        $this->assertTrue($technician->fresh()->is_available_for_dispatch);
    }

    public function test_technician_availability_leave_special_availability_and_overlap_prevention(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $techUser = User::factory()->withRole(UserRole::Technician)->create();
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-100001',
            'nic' => '199212345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'is_available_for_dispatch' => true,
        ]);

        // Save 7-day weekly schedule via API (Mon-Fri 08:30-17:30, Sat/Sun off)
        $daysPayload = [];
        for ($d = 0; $d <= 6; $d++) {
            $daysPayload[] = [
                'day_of_week' => $d,
                'is_working_day' => $d >= 1 && $d <= 5,
                'start_time' => '08:30',
                'end_time' => '17:30',
            ];
        }

        $this->actingAs($techUser, 'sanctum')
            ->putJson('/api/v1/technician/availability/weekly', ['days' => $daysPayload])
            ->assertOk();

        $availabilityService = app(TechnicianAvailabilityService::class);
        $tz = config('app.timezone', 'Asia/Colombo');

        // Next Monday 10:00 - 11:00 should be available
        $nextMonday = Carbon::now($tz)->next(Carbon::MONDAY)->setTime(10, 0);
        $this->assertTrue(
            $availabilityService->evaluateWindowAvailability($technician, $nextMonday, $nextMonday->copy()->addHour())['available']
        );

        // Next Sunday 10:00 - 11:00 should be unavailable
        $nextSunday = Carbon::now($tz)->next(Carbon::SUNDAY)->setTime(10, 0);
        $this->assertFalse(
            $availabilityService->evaluateWindowAvailability($technician, $nextSunday, $nextSunday->copy()->addHour())['available']
        );

        // Special availability makes that Sunday available
        $this->actingAs($techUser, 'sanctum')->postJson('/api/v1/technician/availability/special', [
            'date' => $nextSunday->toDateString(),
            'is_available' => true,
            'start_time' => '09:00',
            'end_time' => '14:00',
            'notes' => 'Sunday overtime',
        ])->assertCreated();

        $this->assertTrue(
            $availabilityService->evaluateWindowAvailability($technician, $nextSunday, $nextSunday->copy()->addHour())['available']
        );

        // Overlapping appointment prevention
        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-100001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-100001',
            'site_name' => 'Site 1',
            'address_line_1' => 'Colombo',
        ]);

        ServiceVisit::query()->create([
            'visit_number' => 'VST-2026-000501',
            'visit_type' => 'complaint',
            'worksite_id' => $worksite->id,
            'technician_id' => $technician->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => $nextMonday->copy(),
            'scheduled_end_at' => $nextMonday->copy()->addHours(2),
            'status' => ServiceVisitStatus::Scheduled,
        ]);

        $overlapCheck = $availabilityService->evaluateWindowAvailability(
            $technician,
            $nextMonday->copy()->addMinutes(30),
            $nextMonday->copy()->addHours(2)
        );
        $this->assertFalse($overlapCheck['available']);

        // Approved leave blocks availability
        $this->actingAs($techUser, 'sanctum')->postJson('/api/v1/technician/availability/leaves', [
            'leave_type' => 'annual',
            'start_date' => $nextMonday->copy()->addDays(1)->toDateString(),
            'end_date' => $nextMonday->copy()->addDays(1)->toDateString(),
            'reason' => 'Personal',
        ])->assertCreated();

        $leave = TechnicianLeave::query()->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.technicians.leaves.approve', $leave))->assertRedirect();

        $tuesdaySlot = $nextMonday->copy()->addDays(1)->setTime(10, 0);
        $this->expectException(DomainException::class);
        $availabilityService->assertAvailableForAppointment($technician, $tuesdaySlot, $tuesdaySlot->copy()->addHour());
    }

    public function test_service_areas_drive_technician_assignment_suggestions(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $colombo = District::query()->where('name', 'Colombo')->firstOrFail();
        $colomboTown1 = $colombo->towns()->firstOrFail();
        $colomboTown2 = $colombo->towns()->skip(1)->firstOrFail();
        $kandy = District::query()->where('name', 'Kandy')->firstOrFail();
        $kandyTown = $kandy->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $techUser1 = User::factory()->withRole(UserRole::Technician)->create(['name' => 'Town Specialist']);
        $tech1 = Technician::query()->create([
            'user_id' => $techUser1->id,
            'position_id' => $position->id,
            'district_id' => $colombo->id,
            'town_id' => $colomboTown1->id,
            'employee_code' => 'TECH-300001',
            'nic' => '199011112222',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'duty_status' => TechnicianDutyStatus::Available,
        ]);

        $techUser2 = User::factory()->withRole(UserRole::Technician)->create(['name' => 'District Generalist']);
        $tech2 = Technician::query()->create([
            'user_id' => $techUser2->id,
            'position_id' => $position->id,
            'district_id' => $kandy->id,
            'town_id' => $kandyTown->id,
            'employee_code' => 'TECH-300002',
            'nic' => '199033334444',
            'address' => 'Kandy',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'duty_status' => TechnicianDutyStatus::Available,
        ]);

        // Assign exact town to Tech 1, entire Colombo district to Tech 2
        $this->actingAs($admin)->post(route('admin.technicians.service-areas.store', $tech1), [
            'district_id' => $colombo->id,
            'town_id' => $colomboTown1->id,
            'is_primary_area' => true,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.technicians.service-areas.store', $tech2), [
            'district_id' => $colombo->id,
            'town_id' => null,
            'is_primary_area' => false,
        ])->assertRedirect();

        $suggestions = app(TechnicianServiceAreaService::class)
            ->suggestTechniciansForLocation($colombo->id, $colomboTown1->id);

        $this->assertCount(2, $suggestions);
        $this->assertSame($tech1->id, $suggestions->first()['technician']->id);

        // Suggestions endpoint works via Admin JSON route
        $this->actingAs($admin)
            ->getJson(route('admin.technicians.suggestions', [
                'district_id' => $colombo->id,
                'town_id' => $colomboTown2->id,
            ]))
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
