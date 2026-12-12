<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Events\PortalStateChanged;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\AppointmentSchedulingService;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintService;
use App\Services\FieldMaintenanceService;
use App\Services\TechnicianAvailabilityService;
use App\Services\UserManagementService;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealtimePortalSyncTest extends TestCase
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

    public function test_role_broadcast_channels_enforce_active_role_authorization(): void
    {
        Config::set('broadcasting.default', 'reverb');
        Config::set('broadcasting.connections.reverb.key', 'test-key');
        Config::set('broadcasting.connections.reverb.secret', 'test-secret');
        Config::set('broadcasting.connections.reverb.app_id', '123456');
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');

        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $customer = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true]);
        $technician = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true]);
        $inactiveAdmin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => false]);

        $this->actingAs($admin)
            ->post('/broadcasting/auth', ['channel_name' => 'private-admin.updates', 'socket_id' => '123.456'])
            ->assertOk();

        $this->actingAs($customer)
            ->post('/broadcasting/auth', ['channel_name' => 'private-admin.updates', 'socket_id' => '123.456'])
            ->assertForbidden();

        $this->actingAs($inactiveAdmin)
            ->post('/broadcasting/auth', ['channel_name' => 'private-admin.updates', 'socket_id' => '123.456'])
            ->assertForbidden();

        $this->actingAs($technician)
            ->post('/broadcasting/auth', ['channel_name' => 'private-technicians.updates', 'socket_id' => '123.456'])
            ->assertOk();

        $this->actingAs($customer)
            ->post('/broadcasting/auth', ['channel_name' => 'private-technicians.updates', 'socket_id' => '123.456'])
            ->assertForbidden();
    }

    public function test_status_and_workflow_changes_broadcast_portal_state_events_to_affected_roles(): void
    {
        Event::fake([PortalStateChanged::class]);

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
            'site_name' => 'Colombo HQ',
            'address_line_1' => '10 Galle Rd',
        ]);

        $techUser = User::factory()->withRole(UserRole::Technician)->create();
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000001',
            'nic' => '199212345678',
            'address' => 'Colombo 03',
            'approval_status' => TechnicianApprovalStatus::Pending,
            'is_available_for_dispatch' => true,
        ]);

        // 1. Complaint creation -> admin.updates, customer's user channel, and technicians.updates
        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'NVR Offline',
            'description' => 'Main NVR stopped recording.',
            'is_open_for_acceptance' => true,
        ]);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($customerUser, $complaint): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$customerUser->id}", $channels, true)
                && in_array('private-technicians.updates', $channels, true)
                && in_array('complaints', $event->scopes, true)
                && (int) ($event->entities['complaint_id'] ?? 0) === $complaint->id;
        });

        // 2. Technician approval -> admin.updates and technician's user channel
        app(UserManagementService::class)->approveTechnician($technician, $admin);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($techUser, $technician): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return $event->domain === 'technician'
                && in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$techUser->id}", $channels, true)
                && (int) ($event->entities['technician_id'] ?? 0) === $technician->id;
        });

        // 3. Technician assignment -> admin, customer, technician, and technicians.updates
        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($customerUser, $techUser, $complaint): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$customerUser->id}", $channels, true)
                && in_array("private-App.Models.User.{$techUser->id}", $channels, true)
                && in_array('private-technicians.updates', $channels, true)
                && (int) ($event->entities['complaint_id'] ?? 0) === $complaint->id;
        });

        // 4. Internal comment -> admin and technician only, NEVER customer
        Event::fake([PortalStateChanged::class]);
        app(ComplaintService::class)->addComment($complaint->fresh(), $admin, 'Internal dispatch note.', true);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($customerUser, $techUser): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return $event->domain === 'complaint_comment'
                && in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$techUser->id}", $channels, true)
                && ! in_array("private-App.Models.User.{$customerUser->id}", $channels, true);
        });

        // 5. Appointment proposal, visit markEnRoute, and service report submission
        Event::fake([PortalStateChanged::class]);
        $scheduler = app(AppointmentSchedulingService::class);
        $proposal = $scheduler->proposeByTechnician($complaint->fresh(), $technician, $techUser, [
            'appointment_date' => now($tz)->addDay()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'work_plan' => 'Check NVR power supply.',
        ]);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($customerUser, $techUser): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return in_array('appointments', $event->scopes, true)
                && in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$customerUser->id}", $channels, true)
                && in_array("private-App.Models.User.{$techUser->id}", $channels, true);
        });

        $visit = $scheduler->acceptProposal($proposal, $customerUser);
        $maintenance = app(FieldMaintenanceService::class);

        Event::fake([PortalStateChanged::class]);
        $maintenance->markEnRoute($visit, $techUser);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($customerUser, $techUser, $visit): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return in_array('visits', $event->scopes, true)
                && in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$customerUser->id}", $channels, true)
                && in_array("private-App.Models.User.{$techUser->id}", $channels, true)
                && (int) ($event->entities['visit_id'] ?? 0) === $visit->id;
        });

        $maintenance->markArrived($visit, $techUser);
        $maintenance->startJob($visit, $techUser);

        Event::fake([PortalStateChanged::class]);
        $maintenance->completeJobAndSubmitReport($visit, $techUser, [
            'work_performed' => 'Replaced NVR PSU.',
            'resolution_outcome' => 'resolved',
        ]);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($customerUser, $techUser): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return in_array('reports', $event->scopes, true)
                && in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$customerUser->id}", $channels, true)
                && in_array("private-App.Models.User.{$techUser->id}", $channels, true);
        });

        // 6. Leave approval -> admin.updates and technician's user channel
        Event::fake([PortalStateChanged::class]);
        $availabilityService = app(TechnicianAvailabilityService::class);
        $leave = $availabilityService->requestLeave($technician, [
            'leave_type' => 'casual',
            'start_date' => now($tz)->addDays(5)->toDateString(),
            'end_date' => now($tz)->addDays(6)->toDateString(),
            'reason' => 'Family event',
        ]);
        $availabilityService->approveLeave($leave, $admin);

        Event::assertDispatched(PortalStateChanged::class, function (PortalStateChanged $event) use ($techUser, $technician): bool {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

            return $event->domain === 'technician_availability'
                && in_array('private-admin.updates', $channels, true)
                && in_array("private-App.Models.User.{$techUser->id}", $channels, true)
                && in_array('availability', $event->scopes, true)
                && (int) ($event->entities['technician_id'] ?? 0) === $technician->id;
        });

        // 7. Role views render expected data-page-scope / entity / livewire metadata
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-page-scope="dashboard"', false)
            ->assertSee('data-page-livewire="admin.dashboard"', false);

        $this->actingAs($customerUser)
            ->get(route('customer.complaints.index'))
            ->assertOk()
            ->assertSee('data-page-scope="complaints"', false)
            ->assertSee('data-page-entity-id=""', false);

        $this->actingAs($customerUser)
            ->get(route('customer.complaints.show', $complaint))
            ->assertOk()
            ->assertSee('data-page-scope="complaints"', false)
            ->assertSee('data-page-entity-id="'.$complaint->id.'"', false);

        $this->actingAs($techUser)
            ->get(route('technician.complaints.index'))
            ->assertOk()
            ->assertSee('data-page-scope="complaints"', false)
            ->assertSee('data-user-role="technician"', false);
    }
}
