<?php

namespace Tests\Feature;

use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Enums\UserRole;
use App\Events\TechnicianLocationUpdated;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianLocationSession;
use App\Models\TechnicianLocationUpdate;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\AppointmentSchedulingService;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintService;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LocationTrackingTest extends TestCase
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

    public function test_technician_session_lifecycle_coordinate_validation_broadcast_and_stale_rejection(): void
    {
        Event::fake([TechnicianLocationUpdated::class]);

        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint, $visit] = $this->createVisitFixture(now(config('app.timezone'))->addDay());

        $tz = config('app.timezone', 'Asia/Colombo');

        // Off-duty continuous tracking without an active job is rejected
        $technician->update(['duty_status' => TechnicianDutyStatus::OffDuty]);
        Sanctum::actingAs($techUser);

        $this->postJson('/api/v1/technician/tracking/sessions/start', [
            'session_type' => 'shift',
        ])->assertUnprocessable()
            ->assertJsonPath('error_code', 'CONTINUOUS_TRACKING_PROHIBITED');

        $this->postJson('/api/v1/technician/tracking/sessions/start', [
            'session_type' => 'en_route',
        ])->assertUnprocessable()
            ->assertJsonPath('error_code', 'WORK_CONTEXT_REQUIRED');

        // Mark On The Way and start legitimate job-scoped session
        $this->postJson("/api/v1/technician/visits/{$visit->id}/en-route")->assertOk();

        $startRes = $this->postJson('/api/v1/technician/tracking/sessions/start', [
            'service_visit_id' => $visit->id,
            'session_type' => 'en_route',
            'latitude' => 6.927079,
            'longitude' => 79.861244,
            'accuracy_m' => 12.5,
            'device_platform' => 'android',
        ]);

        $startRes->assertCreated()
            ->assertJsonPath('data.complaint_id', $complaint->id)
            ->assertJsonPath('data.service_visit_id', $visit->id)
            ->assertJsonPath('data.status', 'active');

        $sessionId = (int) $startRes->json('data.id');

        // Verify broadcast event fired onto private admin & customer channels
        Event::assertDispatched(TechnicianLocationUpdated::class, function (TechnicianLocationUpdated $event) use ($complaint): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return in_array('private-admin.technician-locations', $channels, true)
                && in_array("private-customer.complaint.{$complaint->id}", $channels, true);
        });

        // Invalid coordinates and stale/mocked timestamps are rejected
        $this->postJson('/api/v1/technician/tracking/updates', [
            'location_session_id' => $sessionId,
            'latitude' => 95.1234,
            'longitude' => 79.8612,
        ])->assertUnprocessable();

        $this->postJson('/api/v1/technician/tracking/updates', [
            'location_session_id' => $sessionId,
            'latitude' => 6.9300,
            'longitude' => 79.8650,
            'is_mocked' => true,
        ])->assertUnprocessable()
            ->assertJsonPath('error_code', 'MOCK_LOCATION_REJECTED');

        $this->postJson('/api/v1/technician/tracking/updates', [
            'location_session_id' => $sessionId,
            'latitude' => 6.9300,
            'longitude' => 79.8650,
            'recorded_at' => now($tz)->subMinutes(90)->toIso8601String(),
        ])->assertUnprocessable()
            ->assertJsonPath('error_code', 'STALE_LOCATION_UPDATE');

        // Valid batch location update succeeds
        $this->postJson('/api/v1/technician/tracking/updates', [
            'location_session_id' => $sessionId,
            'points' => [
                [
                    'latitude' => 6.931000,
                    'longitude' => 79.863000,
                    'accuracy_m' => 10.2,
                    'speed_mps' => 8.5,
                    'heading_deg' => 145.0,
                    'recorded_at' => now($tz)->subSeconds(10)->toIso8601String(),
                ],
                [
                    'latitude' => 6.935500,
                    'longitude' => 79.869100,
                    'accuracy_m' => 9.0,
                    'speed_mps' => 9.1,
                    'heading_deg' => 150.0,
                    'recorded_at' => now($tz)->toIso8601String(),
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.stored_updates', 2);

        $this->getJson('/api/v1/technician/tracking/status')
            ->assertOk()
            ->assertJsonPath('data.is_tracking', true)
            ->assertJsonPath('data.active_session.complaint_number', $complaint->complaint_number);

        // End tracking session explicitly -> further updates rejected
        $this->postJson("/api/v1/technician/tracking/sessions/{$sessionId}/end", [
            'latitude' => 6.935500,
            'longitude' => 79.869100,
        ])->assertOk()
            ->assertJsonPath('data.status', 'ended');

        $this->postJson('/api/v1/technician/tracking/updates', [
            'location_session_id' => $sessionId,
            'latitude' => 6.9400,
            'longitude' => 79.8700,
        ])->assertUnprocessable()
            ->assertJsonPath('error_code', 'TRACKING_SESSION_INACTIVE');
    }

    public function test_customer_tracking_visibility_isolation_and_automatic_stop_on_job_completion(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        // Schedule visit 3 days from now (NOT approaching yet)
        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint, $visit] = $this->createVisitFixture(now($tz)->addDays(3));

        $otherCustomerUser = User::factory()->withRole(UserRole::Customer)->create();
        Customer::query()->create(['user_id' => $otherCustomerUser->id, 'customer_code' => 'CUS-000099']);

        Sanctum::actingAs($techUser);
        $sessionRes = $this->postJson('/api/v1/technician/tracking/sessions/start', [
            'service_visit_id' => $visit->id,
            'session_type' => 'en_route',
            'latitude' => 6.927100,
            'longitude' => 79.861200,
        ])->assertCreated();

        // Other customer MUST be denied access with 403
        Sanctum::actingAs($otherCustomerUser);
        $this->getJson("/api/v1/customer/complaints/{$complaint->id}/tracking")->assertForbidden();

        // Owning customer cannot see coordinates before visit approaches or technician activates On The Way
        Sanctum::actingAs($customerUser);
        $this->getJson("/api/v1/customer/complaints/{$complaint->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.tracking_active', false)
            ->assertJsonPath('data.location', null);

        // Technician marks On The Way -> customer tracking immediately becomes active!
        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/visits/{$visit->id}/en-route")->assertOk();

        Sanctum::actingAs($customerUser);
        $this->getJson("/api/v1/customer/complaints/{$complaint->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.tracking_active', true)
            ->assertJsonPath('data.location.latitude', 6.9271)
            ->assertJsonPath('data.location.longitude', 79.8612);

        // Complete the visit -> tracking session auto-ends and customer loses visibility immediately!
        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/visits/{$visit->id}/arrived")->assertOk();
        $this->postJson("/api/v1/technician/visits/{$visit->id}/start")->assertOk();
        $this->postJson("/api/v1/technician/visits/{$visit->id}/complete", [
            'work_performed' => 'Resolved NVR link loss.',
            'resolution_outcome' => 'resolved',
        ])->assertCreated();

        $this->assertSame('ended', TechnicianLocationSession::query()->findOrFail($sessionRes->json('data.id'))->status);

        Sanctum::actingAs($customerUser);
        $this->getJson("/api/v1/customer/complaints/{$complaint->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.tracking_active', false)
            ->assertJsonPath('data.location', null);
    }

    public function test_admin_live_tracking_filters_authorization_and_retention_pruning(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint, $visit] = $this->createVisitFixture(now($tz)->addHour());

        // Create second technician with stale location data and off-duty status
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $staleTechUser = User::factory()->withRole(UserRole::Technician)->create(['name' => 'Stale Tech']);
        $staleTech = Technician::query()->create([
            'user_id' => $staleTechUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000002',
            'nic' => '199012345678',
            'address' => 'Kandy',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now(),
            'duty_status' => TechnicianDutyStatus::OffDuty,
            'is_available_for_dispatch' => true,
            'last_latitude' => 7.2906,
            'last_longitude' => 80.6337,
            'last_location_at' => now($tz)->subMinutes(45),
        ]);

        // Technician 1 marks En Route & sends live GPS
        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/visits/{$visit->id}/en-route")->assertOk();
        $sessionRes = $this->postJson('/api/v1/technician/tracking/sessions/start', [
            'service_visit_id' => $visit->id,
            'session_type' => 'en_route',
            'latitude' => 6.9271,
            'longitude' => 79.8612,
        ])->assertCreated();

        // Non-admin blocked from Admin Live Tracking Web & API
        Sanctum::actingAs($customerUser);
        $this->getJson('/api/v1/admin/tracking/technicians')->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.tracking.index'))->assertForbidden();

        // Admin views web map & filters API
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/tracking/technicians?filter=en_route')
            ->assertOk()
            ->assertJsonCount(1, 'data.technicians')
            ->assertJsonPath('data.technicians.0.employee_code', 'TECH-000001')
            ->assertJsonPath('data.technicians.0.assigned_complaint_number', $complaint->complaint_number);

        $this->getJson('/api/v1/admin/tracking/technicians?filter=stale')
            ->assertOk()
            ->assertJsonCount(1, 'data.technicians')
            ->assertJsonPath('data.technicians.0.employee_code', 'TECH-000002');

        $this->actingAs($admin)
            ->get(route('admin.tracking.index'))
            ->assertOk()
            ->assertSee($technician->employee_code)
            ->assertSee($complaint->complaint_number);

        // Insert old update beyond retention_days and expired active session -> verify tracking:prune cleans them
        $expiredSession = TechnicianLocationSession::query()->create([
            'technician_id' => $staleTech->id,
            'session_type' => 'shift',
            'status' => 'active',
            'started_at' => now($tz)->subDays(100),
            'expires_at' => now($tz)->subDays(99),
        ]);

        $oldUpdate = TechnicianLocationUpdate::query()->create([
            'location_session_id' => $expiredSession->id,
            'technician_id' => $staleTech->id,
            'latitude' => 7.2906,
            'longitude' => 80.6337,
            'recorded_at' => now($tz)->subDays(120),
            'created_at' => now($tz)->subDays(120),
        ]);

        $this->artisan('tracking:prune')->assertSuccessful();

        $this->assertSame('expired', $expiredSession->fresh()->status);
        $this->assertDatabaseMissing('technician_location_updates', ['id' => $oldUpdate->id]);
        $this->assertDatabaseHas('technician_location_updates', ['location_session_id' => $sessionRes->json('data.id')]);
    }

    /**
     * @return array{0: User, 1: User, 2: Customer, 3: CustomerWorksite, 4: User, 5: Technician, 6: Complaint, 7: ServiceVisit}
     */
    private function createVisitFixture($scheduledStart): array
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Colombo Port Yard',
            'address_line_1' => '15 Marine Drive',
        ]);

        $techUser = User::factory()->withRole(UserRole::Technician)->create();
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000001',
            'nic' => '199312345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now(),
            'duty_status' => TechnicianDutyStatus::Available,
            'is_available_for_dispatch' => true,
        ]);

        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->where('code', 'normal')->firstOrFail();

        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'NVR Offline',
            'description' => 'Storage bay controller unresponsive.',
        ]);

        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        $visit = app(AppointmentSchedulingService::class)->adminScheduleAppointment($complaint, $technician->id, $admin, [
            'appointment_date' => $scheduledStart->toDateString(),
            'start_time' => $scheduledStart->format('H:i'),
            'end_time' => $scheduledStart->copy()->addHours(2)->format('H:i'),
            'work_plan' => 'Hardware health check',
        ]);

        return [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint->fresh(), $visit];
    }
}
