<?php

namespace Tests\Feature;

use App\Enums\AppointmentProposalStatus;
use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintAppointmentProposal;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\AppointmentSchedulingService;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintService;
use App\Services\TechnicianAvailabilityService;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppointmentSchedulingTest extends TestCase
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

    public function test_technician_proposes_and_customer_accepts_creating_confirmed_visit_without_extra_attempt(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint] = $this->createAssignedComplaintFixture();

        $targetDate = now($tz)->addDays(2)->toDateString();

        // Technician proposes Attempt 1 via API v1
        Sanctum::actingAs($techUser);
        $proposeResponse = $this->postJson("/api/v1/technician/complaints/{$complaint->id}/proposals", [
            'appointment_date' => $targetDate,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'estimated_duration_minutes' => 120,
            'work_plan' => 'Inspect main gate PoE switch and replace RJ45 connectors.',
            'additional_notes' => 'Requires ladder access to security booth.',
        ]);

        $proposeResponse->assertCreated()
            ->assertJsonPath('data.attempt_number', 1)
            ->assertJsonPath('data.status', AppointmentProposalStatus::PendingCustomerApproval->value);

        $proposal = ComplaintAppointmentProposal::query()->firstOrFail();
        $this->assertSame(ComplaintStatus::AwaitingCustomerApproval, $complaint->fresh()->current_status);
        $this->assertTrue(
            $customerUser->notifications()->get()->contains(
                fn ($n): bool => ($n->data['event_type'] ?? null) === 'appointment_proposed'
            )
        );

        // Customer cannot accept or reject without owning complaint; rejecting without reason fails validation
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/proposals/{$proposal->id}/reject", ['reason' => 'no'])
            ->assertUnprocessable();

        // Customer accepts proposal
        $acceptResponse = $this->postJson("/api/v1/customer/proposals/{$proposal->id}/accept");
        $acceptResponse->assertOk()
            ->assertJsonPath('data.appointment.visit_number', 'VST-000001')
            ->assertJsonPath('data.appointment.status', ServiceVisitStatus::Scheduled->value);

        $proposal->refresh();
        $this->assertSame(AppointmentProposalStatus::Accepted, $proposal->status);
        $this->assertNotNull($proposal->responded_at);
        $this->assertNotNull($proposal->service_visit_id);

        // Acceptance must NOT create a second proposal attempt
        $this->assertSame(1, ComplaintAppointmentProposal::query()->where('complaint_id', $complaint->id)->count());
        $this->assertSame(ComplaintStatus::Scheduled, $complaint->fresh()->current_status);
        $this->assertTrue(
            $techUser->notifications()->get()->contains(
                fn ($n): bool => ($n->data['event_type'] ?? null) === 'appointment_accepted'
            )
        );

        // Customer appointments page and Technician appointments page render cleanly
        $this->actingAs($customerUser)
            ->get(route('customer.appointments.index'))
            ->assertOk()
            ->assertSee('VST-000001');

        $this->actingAs($techUser)
            ->get(route('technician.appointments.index'))
            ->assertOk()
            ->assertSee('VST-000001');
    }

    public function test_three_attempt_limit_preserves_history_escalates_on_third_rejection_and_admin_resolves(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint] = $this->createAssignedComplaintFixture();

        $baseDate = now($tz)->addDays(3);

        // Attempt 1 -> propose & customer rejects
        $this->actingAs($techUser)
            ->post(route('technician.complaints.proposals.store', $complaint), [
                'appointment_date' => $baseDate->toDateString(),
                'start_time' => '09:00',
                'end_time' => '11:00',
                'work_plan' => 'Attempt 1 diagnostics',
            ])
            ->assertRedirect();

        $attempt1 = ComplaintAppointmentProposal::query()->where('complaint_id', $complaint->id)->where('attempt_number', 1)->firstOrFail();

        $this->actingAs($customerUser)
            ->post(route('customer.proposals.reject', $attempt1), ['reason' => 'Site manager unavailable on this day.'])
            ->assertRedirect();

        $this->assertSame(ComplaintStatus::Assigned, $complaint->fresh()->current_status);

        // Attempt 2 -> propose & customer rejects
        $this->actingAs($techUser)
            ->post(route('technician.complaints.proposals.store', $complaint), [
                'appointment_date' => $baseDate->copy()->addDay()->toDateString(),
                'start_time' => '13:00',
                'end_time' => '15:00',
                'work_plan' => 'Attempt 2 afternoon window',
            ])
            ->assertRedirect();

        $attempt2 = ComplaintAppointmentProposal::query()->where('complaint_id', $complaint->id)->where('attempt_number', 2)->firstOrFail();

        $this->actingAs($customerUser)
            ->post(route('customer.proposals.reject', $attempt2), ['reason' => 'Afternoon power shutdown planned.'])
            ->assertRedirect();

        $this->assertSame(ComplaintStatus::Assigned, $complaint->fresh()->current_status);

        // Attempt 3 -> propose & customer rejects -> triggers Admin Review Required
        $this->actingAs($techUser)
            ->post(route('technician.complaints.proposals.store', $complaint), [
                'appointment_date' => $baseDate->copy()->addDays(2)->toDateString(),
                'start_time' => '10:00',
                'end_time' => '12:00',
                'work_plan' => 'Attempt 3 final proposed slot',
            ])
            ->assertRedirect();

        $attempt3 = ComplaintAppointmentProposal::query()->where('complaint_id', $complaint->id)->where('attempt_number', 3)->firstOrFail();

        $this->actingAs($customerUser)
            ->post(route('customer.proposals.reject', $attempt3), ['reason' => 'Warehouse closed for stock audit.'])
            ->assertRedirect();

        $complaint->refresh();
        $this->assertSame(ComplaintStatus::AdminReviewRequired, $complaint->current_status);

        // All 3 historical proposals remain intact & un-overwritten
        $this->assertSame(3, $complaint->appointmentProposals()->count());
        $this->assertDatabaseHas('complaint_appointment_proposals', ['id' => $attempt1->id, 'rejection_reason' => 'Site manager unavailable on this day.']);
        $this->assertDatabaseHas('complaint_appointment_proposals', ['id' => $attempt2->id, 'rejection_reason' => 'Afternoon power shutdown planned.']);
        $this->assertDatabaseHas('complaint_appointment_proposals', ['id' => $attempt3->id, 'rejection_reason' => 'Warehouse closed for stock audit.']);

        // Backend strictly rejects 4th technician proposal even if complaint status were forcibly set back to Assigned
        $complaint->update(['current_status' => ComplaintStatus::Assigned]);

        try {
            app(AppointmentSchedulingService::class)->proposeByTechnician($complaint, $technician, $techUser, [
                'appointment_date' => $baseDate->copy()->addDays(3)->toDateString(),
                'start_time' => '09:00',
                'end_time' => '11:00',
                'work_plan' => 'Illegal 4th attempt',
            ]);
            $this->fail('Expected MAX_PROPOSALS_REACHED DomainException on 4th proposal attempt.');
        } catch (DomainException $e) {
            $this->assertSame('MAX_PROPOSALS_REACHED', $e->errorCode);
        }

        // Restore AdminReviewRequired, then Admin intervenes via Admin Schedule endpoint
        $complaint->update(['current_status' => ComplaintStatus::AdminReviewRequired]);

        $this->actingAs($admin)
            ->post(route('admin.appointments.schedule', $complaint), [
                'technician_id' => $technician->id,
                'appointment_date' => $baseDate->copy()->addDays(4)->toDateString(),
                'start_time' => '08:30',
                'end_time' => '10:30',
                'work_plan' => 'Confirmed morning slot coordinated with warehouse manager.',
            ])
            ->assertRedirect();

        $complaint->refresh();
        $this->assertSame(ComplaintStatus::Scheduled, $complaint->current_status);
        $this->assertDatabaseHas('service_visits', [
            'complaint_id' => $complaint->id,
            'technician_id' => $technician->id,
            'status' => ServiceVisitStatus::Scheduled->value,
        ]);
    }

    public function test_availability_leave_working_hours_and_overlap_prevention_are_enforced(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint1] = $this->createAssignedComplaintFixture();
        $complaint2 = $this->createExtraAssignedComplaint($customer, $worksite, $technician, 'CMP-000002');

        $availabilityService = app(TechnicianAvailabilityService::class);
        $targetDay = now($tz)->addDays(5);

        // Configure weekly availability: working 08:30 - 17:30 every day except target weekday+1 off
        $weeklyDays = [];
        for ($d = 0; $d <= 6; $d++) {
            $weeklyDays[] = [
                'day_of_week' => $d,
                'is_working_day' => $d !== $targetDay->copy()->addDay()->dayOfWeek,
                'start_time' => '08:30',
                'end_time' => '17:30',
            ];
        }
        $availabilityService->saveWeeklySchedule($technician, $weeklyDays);

        // Request & approve leave on targetDay + 2
        $leaveDate = $targetDay->copy()->addDays(2)->toDateString();
        $leave = $availabilityService->requestLeave($technician, [
            'leave_type' => 'annual',
            'start_date' => $leaveDate,
            'end_date' => $leaveDate,
            'auto_approve' => true,
        ]);
        $this->assertSame('approved', $leave->status);

        $scheduler = app(AppointmentSchedulingService::class);

        // 1. Rejects slot on approved leave date
        try {
            $scheduler->proposeByTechnician($complaint1, $technician, $techUser, [
                'appointment_date' => $leaveDate,
                'start_time' => '09:00',
                'end_time' => '11:00',
                'work_plan' => 'Should fail due to leave',
            ]);
            $this->fail('Expected leave conflict exception');
        } catch (DomainException $e) {
            $this->assertSame('APPOINTMENT_CONFLICT', $e->errorCode);
        }

        // 2. Rejects slot outside working hours (18:00 - 19:30)
        try {
            $scheduler->proposeByTechnician($complaint1, $technician, $techUser, [
                'appointment_date' => $targetDay->toDateString(),
                'start_time' => '18:00',
                'end_time' => '19:30',
                'work_plan' => 'After hours check',
            ]);
            $this->fail('Expected working hours conflict exception');
        } catch (DomainException $e) {
            $this->assertSame('APPOINTMENT_CONFLICT', $e->errorCode);
        }

        // 3. Rejects slot on non-working weekday (targetDay + 1)
        try {
            $scheduler->proposeByTechnician($complaint1, $technician, $techUser, [
                'appointment_date' => $targetDay->copy()->addDay()->toDateString(),
                'start_time' => '09:00',
                'end_time' => '11:00',
                'work_plan' => 'Non-working weekday check',
            ]);
            $this->fail('Expected non-working day conflict exception');
        } catch (DomainException $e) {
            $this->assertSame('APPOINTMENT_CONFLICT', $e->errorCode);
        }

        // 4. Valid slot proposed for complaint 1 -> prevents overlapping pending proposal on complaint 2!
        $proposal1 = $scheduler->proposeByTechnician($complaint1, $technician, $techUser, [
            'appointment_date' => $targetDay->toDateString(),
            'start_time' => '10:00',
            'end_time' => '12:00',
            'work_plan' => 'Confirmed morning work',
        ]);

        try {
            $scheduler->proposeByTechnician($complaint2, $technician, $techUser, [
                'appointment_date' => $targetDay->toDateString(),
                'start_time' => '11:00',
                'end_time' => '13:00',
                'work_plan' => 'Overlapping pending proposal',
            ]);
            $this->fail('Expected pending proposal overlap exception');
        } catch (DomainException $e) {
            $this->assertSame('PROPOSAL_TIME_CONFLICT', $e->errorCode);
        }

        // 5. Customer accepts proposal1 -> ServiceVisit confirmed -> overlapping proposal on complaint 2 blocked by confirmed visit overlap!
        $scheduler->acceptProposal($proposal1, $customerUser);

        try {
            $scheduler->proposeByTechnician($complaint2, $technician, $techUser, [
                'appointment_date' => $targetDay->toDateString(),
                'start_time' => '11:30',
                'end_time' => '13:00',
                'work_plan' => 'Overlapping confirmed visit',
            ]);
            $this->fail('Expected confirmed appointment overlap exception');
        } catch (DomainException $e) {
            $this->assertSame('APPOINTMENT_CONFLICT', $e->errorCode);
        }
    }

    public function test_admin_appointment_calendar_filters_and_cancellation_workflow(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint] = $this->createAssignedComplaintFixture();

        $date = now($tz)->addDays(2);
        $visit = app(AppointmentSchedulingService::class)->adminScheduleAppointment($complaint, $technician->id, $admin, [
            'appointment_date' => $date->toDateString(),
            'start_time' => '09:30',
            'end_time' => '11:30',
            'work_plan' => 'Full camera calibration',
        ]);

        // Admin calendar view renders with visit and filters
        $this->actingAs($admin)
            ->get(route('admin.appointments.index', [
                'month' => $date->format('Y-m'),
                'technician_id' => $technician->id,
                'customer_id' => $customer->id,
                'view_filter' => 'upcoming',
            ]))
            ->assertOk()
            ->assertSee($visit->visit_number)
            ->assertSee($technician->user->name);

        // Cancel visit and verify Cancelled view filter renders it cleanly
        $this->actingAs($admin)
            ->post(route('admin.appointments.cancel', $visit), ['reason' => 'Customer requested cancellation'])
            ->assertRedirect();

        $this->assertSame(ServiceVisitStatus::Cancelled, $visit->fresh()->status);

        $this->actingAs($admin)
            ->get(route('admin.appointments.index', ['view_filter' => 'cancelled']))
            ->assertOk()
            ->assertSee($visit->visit_number);

        // Detail views render with proposal & visit history
        $this->actingAs($admin)->get(route('admin.complaints.show', $complaint))->assertOk();
        $this->actingAs($customerUser)->get(route('customer.complaints.show', $complaint))->assertOk();
        $this->actingAs($techUser)->get(route('technician.complaints.show', $complaint))->assertOk();
    }

    /**
     * @return array{0: User, 1: User, 2: Customer, 3: CustomerWorksite, 4: User, 5: Technician, 6: Complaint}
     */
    private function createAssignedComplaintFixture(): array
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
            'site_name' => 'Colombo Warehouse',
            'address_line_1' => '88 Baseline Rd',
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

        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->where('code', 'normal')->firstOrFail();

        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Gate NVR connectivity drop',
            'description' => 'Cameras disconnecting intermittently on port 4.',
        ]);

        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        return [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint->fresh()];
    }

    private function createExtraAssignedComplaint(Customer $customer, CustomerWorksite $worksite, Technician $technician, string $number): Complaint
    {
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->where('code', 'normal')->firstOrFail();
        $admin = User::role('admin')->firstOrFail();

        $complaint = Complaint::query()->create([
            'complaint_number' => $number,
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'reported_by_user_id' => $customer->user_id,
            'title' => 'Secondary Switch Issue',
            'description' => 'Rack switch fan failure alert.',
            'current_status' => ComplaintStatus::Submitted,
        ]);

        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        return $complaint->fresh();
    }
}
