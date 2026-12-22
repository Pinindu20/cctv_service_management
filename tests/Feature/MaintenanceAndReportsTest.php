<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use App\Models\Technician;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MaintenanceAndReportsTest extends TestCase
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

    public function test_full_technician_job_workflow_report_pdf_confirmation_and_feedback(): void
    {
        Storage::fake('private');

        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint, $visit] = $this->createScheduledVisitFixture();
        $otherCustomerUser = User::factory()->withRole(UserRole::Customer)->create();
        Customer::query()->create(['user_id' => $otherCustomerUser->id, 'customer_code' => 'CUS-000099']);

        // 1. View job details
        $this->actingAs($techUser)
            ->get(route('technician.visits.show', $visit))
            ->assertOk()
            ->assertSee($visit->visit_number);

        // 2. Mark On The Way
        $this->actingAs($techUser)->post(route('technician.visits.en-route', $visit))->assertRedirect();
        $this->assertSame(ServiceVisitStatus::EnRoute, $visit->fresh()->status);

        // 3. Mark Arrived
        $this->actingAs($techUser)->post(route('technician.visits.arrived', $visit), [
            'latitude' => 6.9271,
            'longitude' => 79.8612,
        ])->assertRedirect();
        $this->assertSame(ServiceVisitStatus::Arrived, $visit->fresh()->status);

        // 4. Start Job -> also moves Complaint to InProgress
        $this->actingAs($techUser)->post(route('technician.visits.start', $visit))->assertRedirect();
        $this->assertSame(ServiceVisitStatus::InProgress, $visit->fresh()->status);
        $this->assertSame(ComplaintStatus::InProgress, $complaint->fresh()->current_status);

        // 5. Update progress
        $this->actingAs($techUser)->post(route('technician.visits.progress', $visit), [
            'note' => 'Testing PoE injector and uplink SFP port.',
        ])->assertRedirect();
        $this->assertCount(4, $visit->fresh()->progress_updates);

        // 6. Upload Before Photos
        $beforeImg = UploadedFile::fake()->image('before-rack.jpg', 400, 300);
        $this->actingAs($techUser)->post(route('technician.visits.photos.store', $visit), [
            'photo_category' => 'before',
            'photos' => [$beforeImg],
            'caption' => 'Loose PoE termination',
        ])->assertRedirect();

        // 8. Add Used Materials
        $this->actingAs($techUser)->post(route('technician.visits.materials.store', $visit), [
            'material_name' => 'Cat6 Shielded RJ45 Plugs',
            'part_code' => 'RJ45-CAT6-10',
            'quantity' => 4,
            'unit' => 'pcs',
            'unit_cost' => 120.00,
            'notes' => 'Re-terminated gate camera drop',
        ])->assertRedirect();

        // 9. Upload After Photos
        $afterImg = UploadedFile::fake()->image('after-rack.jpg', 400, 300);
        $this->actingAs($techUser)->post(route('technician.visits.photos.store', $visit), [
            'photo_category' => 'after',
            'photos' => [$afterImg],
            'caption' => 'Live feed restored on NVR Ch 3',
        ])->assertRedirect();

        // 7 & 10. Complete Job & Submit Structured Service Report with signature
        $sigFile = UploadedFile::fake()->image('signature.png', 200, 80);
        $this->actingAs($techUser)->post(route('technician.visits.complete', $visit), [
            'problem_description' => 'Gate camera showing No Video Signal on Ch 3',
            'problems_identified' => 'Corroded outdoor RJ45 connector causing PoE drop',
            'work_performed' => 'Re-terminated Cat6 outdoor cable with waterproof boot and verified NVR recording.',
            'replaced_equipment' => '1x Waterproof RJ45 Coupler Boot',
            'additional_notes' => 'Advised quarterly junction box seal inspection.',
            'resolution_outcome' => 'resolved',
            'customer_representative_name' => 'Nuwan Perera',
            'customer_representative_phone' => '0771112223',
            'customer_signature' => $sigFile,
        ])->assertRedirect();

        $visit->refresh();
        $report = ServiceReport::query()->with(['attachments', 'materials'])->firstOrFail();

        $this->assertSame('RPT-000001', $report->report_number);
        $this->assertSame(ServiceVisitStatus::Completed, $visit->status);
        $this->assertNotNull($visit->completed_at);
        $this->assertNotNull($report->customer_signature_path);
        $this->assertSame(ComplaintStatus::CompletedAwaitingConfirmation, $complaint->fresh()->current_status);
        $this->assertCount(2, $report->attachments);
        $this->assertCount(1, $report->materials);

        // Authorized PDF downloads (Admin, Customer, Technician succeed; Other customer blocked with 403)
        $pdfResponse = $this->actingAs($customerUser)
            ->get(route('customer.complaints.reports.pdf', [$complaint, $report]))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        $this->actingAs($admin)->get(route('admin.reports.pdf', $report))->assertOk();
        $this->actingAs($techUser)->get(route('technician.visits.report.pdf', $visit))->assertOk();

        Sanctum::actingAs($otherCustomerUser);
        $this->get("/api/v1/reports/{$report->id}/pdf")->assertForbidden();

        Sanctum::actingAs($customerUser);
        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.report_number', 'RPT-000001')
            ->assertJsonPath('data.complaint_number', $complaint->complaint_number)
            ->assertJsonCount(1, 'data.before_images')
            ->assertJsonCount(1, 'data.after_images')
            ->assertJsonCount(1, 'data.used_materials');

        // Customer confirms completion
        $this->actingAs($customerUser)
            ->post(route('customer.complaints.confirm-completion', $complaint))
            ->assertRedirect();

        $this->assertSame(ComplaintStatus::Completed, $complaint->fresh()->current_status);

        // Customer submits 1-5 multi-criteria feedback
        $this->actingAs($customerUser)
            ->post(route('customer.feedback.store', $complaint), [
                'rating' => 5,
                'technician_rating' => 5,
                'service_quality_rating' => 4,
                'punctuality_rating' => 5,
                'comments' => 'Quick resolution and neat cable work.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('complaint_feedback', [
            'complaint_id' => $complaint->id,
            'rating' => 5,
            'technician_rating' => 5,
            'service_quality_rating' => 4,
            'punctuality_rating' => 5,
        ]);

        // Duplicate feedback is strictly prevented
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/complaints/{$complaint->id}/feedback", [
            'rating' => 4,
            'technician_rating' => 4,
            'service_quality_rating' => 4,
            'punctuality_rating' => 4,
        ])->assertUnprocessable()
            ->assertJsonPath('error_code', 'FEEDBACK_ALREADY_SUBMITTED');

        // Admin Reports UI renders cleanly
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk()->assertSee('RPT-000001');
        $this->actingAs($admin)->get(route('admin.reports.show', $report))->assertOk()->assertSee('Cat6 Shielded RJ45 Plugs');
    }

    public function test_customer_can_request_further_inspection_notifying_admin_and_technician_and_reopening(): void
    {
        Storage::fake('private');

        [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint, $visit] = $this->createScheduledVisitFixture();

        // Execute visit quickly via API v1
        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/visits/{$visit->id}/en-route")->assertOk();
        $this->postJson("/api/v1/technician/visits/{$visit->id}/arrived")->assertOk();
        $this->postJson("/api/v1/technician/visits/{$visit->id}/start")->assertOk();

        $this->postJson("/api/v1/technician/visits/{$visit->id}/complete", [
            'work_performed' => 'Restarted NVR and verified Ch 1-4.',
            'resolution_outcome' => 'resolved',
            'materials' => [
                ['material_name' => '12V 2A Power Adapter', 'quantity' => 1, 'unit' => 'pcs'],
            ],
        ])->assertCreated();

        $this->assertSame(ComplaintStatus::CompletedAwaitingConfirmation, $complaint->fresh()->current_status);

        // Customer requests further inspection
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/complaints/{$complaint->id}/request-inspection", [
            'reason' => 'Camera 3 night-vision IR still flickers after dusk.',
        ])->assertOk()
            ->assertJsonPath('data.status', ComplaintStatus::Reopened->value);

        $this->assertSame(ComplaintStatus::Reopened, $complaint->fresh()->current_status);

        // Verify Admin and Technician both received the further inspection notification
        $this->assertTrue(
            $admin->notifications()->get()->contains(
                fn ($n): bool => ($n->data['event_type'] ?? null) === 'further_inspection_requested'
            )
        );
        $this->assertTrue(
            $techUser->notifications()->get()->contains(
                fn ($n): bool => ($n->data['event_type'] ?? null) === 'further_inspection_requested'
            )
        );

        // Technician can propose a follow-up visit immediately on Reopened complaint
        Sanctum::actingAs($techUser);
        $tz = config('app.timezone', 'Asia/Colombo');
        $this->postJson("/api/v1/technician/complaints/{$complaint->id}/proposals", [
            'appointment_date' => now($tz)->addDays(3)->toDateString(),
            'start_time' => '14:00',
            'end_time' => '15:30',
            'work_plan' => 'Follow-up IR illuminator & PSU load test.',
        ])->assertCreated();
    }

    /**
     * @return array{0: User, 1: User, 2: Customer, 3: CustomerWorksite, 4: User, 5: Technician, 6: Complaint, 7: ServiceVisit}
     */
    private function createScheduledVisitFixture(): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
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
            'site_name' => 'Galle Warehouse',
            'address_line_1' => '12 Harbour Rd',
        ]);

        $techUser = User::factory()->withRole(UserRole::Technician)->create();
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000001',
            'nic' => '199212345678',
            'address' => 'Galle',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now(),
            'is_available_for_dispatch' => true,
        ]);

        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->where('code', 'high')->firstOrFail();

        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Gate Camera Offline',
            'description' => 'Camera 3 shows No Video Signal on NVR.',
        ]);

        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        $visit = app(AppointmentSchedulingService::class)->adminScheduleAppointment($complaint, $technician->id, $admin, [
            'appointment_date' => now($tz)->addDay()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'work_plan' => 'Inspect gate camera and NVR uplink.',
        ]);

        return [$admin, $customerUser, $customer, $worksite, $techUser, $technician, $complaint->fresh(), $visit];
    }
}
