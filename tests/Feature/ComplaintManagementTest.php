<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintAssignment;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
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

class ComplaintManagementTest extends TestCase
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

    public function test_seeder_populates_required_cctv_network_catalog_and_priorities(): void
    {
        $this->assertDatabaseHas('complaint_categories', ['slug' => 'cctv', 'name' => 'CCTV']);
        $this->assertDatabaseHas('complaint_categories', ['slug' => 'network', 'name' => 'Network']);

        foreach (['Camera Not Working', 'DVR/NVR Issues', 'No Video Signal', 'Recording Issues', 'Remote Viewing Issues', 'Camera Installation'] as $type) {
            $this->assertDatabaseHas('complaint_service_types', ['name' => $type]);
        }

        foreach (['Internet Issues', 'Router Configuration', 'Switch Problems', 'Wi-Fi Problems', 'LAN Issues', 'Network Installation'] as $type) {
            $this->assertDatabaseHas('complaint_service_types', ['name' => $type]);
        }

        foreach (['Low', 'Normal', 'High', 'Urgent'] as $priority) {
            $this->assertDatabaseHas('complaint_priorities', ['name' => $priority]);
        }
    }

    public function test_customer_can_create_complaint_with_attachments_via_web_and_api_and_unique_cmp_number(): void
    {
        Storage::fake('private');

        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();

        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Colombo HQ',
            'address_line_1' => '100 Galle Road',
        ]);
        $asset = CustomerAsset::query()->create([
            'worksite_id' => $worksite->id,
            'asset_tag' => 'CAM-HQ-01',
            'asset_type' => 'IP Camera',
            'brand' => 'Hikvision',
            'model' => 'DS-2CD2143G2',
        ]);

        $category = ComplaintCategory::query()->where('slug', 'cctv')->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->where('name', 'Camera Not Working')->firstOrFail();
        $priority = ComplaintPriority::query()->where('code', 'urgent')->firstOrFail();

        $photo = UploadedFile::fake()->image('camera-fault.jpg', 640, 480);
        $reportPdf = UploadedFile::fake()->create('diagnostic.pdf', 150, 'application/pdf');

        // Customer Web submission
        $this->actingAs($customerUser)
            ->post(route('customer.complaints.store'), [
                'worksite_id' => $worksite->id,
                'category_id' => $category->id,
                'service_type_id' => $serviceType->id,
                'priority_id' => $priority->id,
                'asset_id' => $asset->id,
                'title' => 'Gate camera offline',
                'description' => 'Front gate dome camera lost PoE link and shows black screen.',
                'is_open_for_acceptance' => true,
                'attachments' => [$photo, $reportPdf],
            ])
            ->assertRedirect();

        $complaint = Complaint::query()->with(['attachments', 'statusHistories'])->firstOrFail();
        $this->assertSame('CMP-000001', $complaint->complaint_number);
        $this->assertSame(ComplaintStatus::PendingAssignment, $complaint->current_status);
        $this->assertTrue($complaint->is_open_for_acceptance);
        $this->assertCount(2, $complaint->attachments);
        $this->assertCount(2, $complaint->statusHistories); // submitted -> pending_assignment

        foreach ($complaint->attachments as $attachment) {
            Storage::disk('private')->assertExists($attachment->file_path);
        }

        // Flutter API v1 submission generates sequential CMP-000002
        Sanctum::actingAs($customerUser);
        $networkCat = ComplaintCategory::query()->where('slug', 'network')->firstOrFail();
        $networkType = ComplaintServiceType::query()->where('category_id', $networkCat->id)->firstOrFail();

        $apiResponse = $this->postJson('/api/v1/customer/complaints', [
            'worksite_id' => $worksite->id,
            'category_id' => $networkCat->id,
            'service_type_id' => $networkType->id,
            'priority_id' => $priority->id,
            'title' => 'Core router dropping WAN',
            'description' => 'Intermittent packet loss across uplink interface every 20 minutes.',
        ]);

        $apiResponse->assertCreated()
            ->assertJsonPath('data.complaint_number', 'CMP-000002')
            ->assertJsonPath('data.source_channel', 'flutter_app');
    }

    public function test_attachment_download_and_deletion_permissions_are_strictly_enforced(): void
    {
        Storage::fake('private');

        [$customerUser, $worksite, $category, $serviceType, $priority] = $this->makeCustomerFixture();
        $otherCustomerUser = User::factory()->withRole(UserRole::Customer)->create();
        Customer::query()->create(['user_id' => $otherCustomerUser->id, 'customer_code' => 'CUS-000099']);

        $admin = User::factory()->withRole(UserRole::Admin)->create();
        [$techUser, $technician] = $this->makeApprovedTechnicianFixture('TECH-000001');

        $service = app(ComplaintService::class);
        $complaint = $service->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'NVR HDD beep error',
            'description' => 'Recorder emits continuous alarm every 30 seconds.',
        ], [
            UploadedFile::fake()->image('nvr-error.png'),
        ]);

        $attachment = $complaint->attachments()->firstOrFail();

        // Owner customer can download
        $this->actingAs($customerUser)
            ->get(route('customer.complaints.attachments.download', [$complaint, $attachment]))
            ->assertOk();

        // Unrelated customer is forbidden
        $this->actingAs($otherCustomerUser)
            ->get(route('customer.complaints.attachments.download', [$complaint, $attachment]))
            ->assertForbidden();

        // Unassigned technician cannot download a private complaint not open for acceptance
        $this->actingAs($techUser)
            ->get(route('technician.complaints.attachments.download', [$complaint, $attachment]))
            ->assertForbidden();

        // Admin assigns technician; now technician can download customer's attachment, but CANNOT delete customer's attachment
        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        $this->actingAs($techUser)
            ->get(route('technician.complaints.attachments.download', [$complaint, $attachment]))
            ->assertOk();

        $this->actingAs($techUser)
            ->delete(route('technician.complaints.attachments.destroy', [$complaint, $attachment]))
            ->assertForbidden();

        // Uploader customer CAN delete their own attachment before closure
        $this->actingAs($customerUser)
            ->delete(route('customer.complaints.attachments.destroy', [$complaint, $attachment]))
            ->assertRedirect();

        $this->assertSoftDeleted('complaint_attachments', ['id' => $attachment->id]);
        Storage::disk('private')->assertMissing($attachment->file_path);
    }

    public function test_admin_manual_assignment_reassignment_and_customer_visibility_of_assigned_technician(): void
    {
        [$customerUser, $worksite, $category, $serviceType, $priority] = $this->makeCustomerFixture();
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        [$tech1User, $tech1] = $this->makeApprovedTechnicianFixture('TECH-000001');
        [$tech2User, $tech2] = $this->makeApprovedTechnicianFixture('TECH-000002');

        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Wi-Fi AP Offline',
            'description' => 'Warehouse ceiling access point has no LED status.',
        ]);

        // Manual assign Tech 1
        $this->actingAs($admin)
            ->post(route('admin.complaints.assign', $complaint), [
                'technician_id' => $tech1->id,
                'notes' => 'Bring PoE injector.',
            ])
            ->assertRedirect();

        $complaint->refresh();
        $this->assertSame(ComplaintStatus::Assigned, $complaint->current_status);
        $this->assertSame(1, ComplaintAssignment::query()->where('complaint_id', $complaint->id)->where('is_active', true)->count());

        // Customer sees assigned technician details via Web and API
        $this->actingAs($customerUser)
            ->get(route('customer.complaints.show', $complaint))
            ->assertOk()
            ->assertSee($tech1User->name)
            ->assertSee('TECH-000001');

        Sanctum::actingAs($customerUser);
        $this->getJson("/api/v1/customer/complaints/{$complaint->id}")
            ->assertOk()
            ->assertJsonPath('data.assigned_technician.technician_id', $tech1->id);

        // Reassign to Tech 2: old assignment deactivated, only one active assignment remains
        $this->actingAs($admin)
            ->post(route('admin.complaints.assign', $complaint), [
                'technician_id' => $tech2->id,
                'reassignment_reason' => 'Tech 1 shifted to urgent outage',
            ])
            ->assertRedirect();

        $this->assertSame(1, ComplaintAssignment::query()->where('complaint_id', $complaint->id)->where('is_active', true)->count());
        $this->assertSame($tech2->id, $complaint->activeAssignment()->firstOrFail()->technician_id);
        $this->assertDatabaseHas('complaint_assignments', [
            'complaint_id' => $complaint->id,
            'technician_id' => $tech1->id,
            'is_active' => false,
        ]);
    }

    public function test_only_approved_technicians_can_accept_open_complaints_once_and_prevent_duplicate_acceptance(): void
    {
        [$customerUser, $worksite, $category, $serviceType, $priority] = $this->makeCustomerFixture();
        [$approvedUser, $approvedTech] = $this->makeApprovedTechnicianFixture('TECH-000001');
        [$secondUser, $secondTech] = $this->makeApprovedTechnicianFixture('TECH-000002');
        [$pendingUser, $pendingTech] = $this->makeApprovedTechnicianFixture('TECH-000003', TechnicianApprovalStatus::Pending);

        $complaint = app(ComplaintService::class)->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'DVR HDMI Output Blank',
            'description' => 'Local monitor shows no HDMI output from NVR.',
            'is_open_for_acceptance' => true,
        ]);

        // Pending technician blocked from API accept endpoint
        Sanctum::actingAs($pendingUser);
        $this->postJson("/api/v1/technician/complaints/{$complaint->id}/accept")
            ->assertForbidden();

        // Approved Tech 1 accepts successfully via API
        Sanctum::actingAs($approvedUser);
        $this->getJson('/api/v1/technician/complaints/available')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/technician/complaints/{$complaint->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', ComplaintStatus::Assigned->value)
            ->assertJsonPath('data.is_open_for_acceptance', false);

        // Second approved technician cannot claim the already assigned complaint (403/409/422)
        $this->expectException(DomainException::class);
        app(ComplaintAssignmentService::class)->acceptByTechnician($complaint->fresh(), $secondTech, $secondUser);
    }

    public function test_lifecycle_transitions_cancellation_reopen_internal_comments_and_catalog_crud(): void
    {
        [$customerUser, $worksite, $category, $serviceType, $priority] = $this->makeCustomerFixture();
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        [$techUser, $technician] = $this->makeApprovedTechnicianFixture('TECH-000001');

        $complaintService = app(ComplaintService::class);
        $complaint = $complaintService->createComplaint($customerUser, [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Recording playback gap',
            'description' => 'Missing footage between midnight and 4 AM.',
        ]);

        // Invalid direct transition Submitted -> Completed must fail with DomainException
        try {
            $complaintService->transitionStatus($complaint, ComplaintStatus::Completed, $admin, 'Skip workflow');
            $this->fail('Expected DomainException for invalid transition.');
        } catch (DomainException $e) {
            $this->assertSame('INVALID_STATUS_TRANSITION', $e->errorCode);
        }

        // Assign -> In Progress -> Completed Awaiting Confirmation -> Customer confirms Completed
        app(ComplaintAssignmentService::class)->assignTechnician($complaint, $technician->id, $admin);

        Sanctum::actingAs($techUser);
        $this->patchJson("/api/v1/technician/complaints/{$complaint->id}/status", [
            'status' => ComplaintStatus::InProgress->value,
            'reason' => 'Arrived onsite and inspecting NVR SATA bay',
        ])->assertOk();

        // Customer cannot cancel once In Progress
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/complaints/{$complaint->id}/cancel", [
            'reason' => 'No longer needed',
        ])->assertForbidden();

        // Technician completes job awaiting confirmation
        Sanctum::actingAs($techUser);
        $this->patchJson("/api/v1/technician/complaints/{$complaint->id}/status", [
            'status' => ComplaintStatus::CompletedAwaitingConfirmation->value,
            'reason' => 'Replaced faulty SATA cable and verified recording',
        ])->assertOk();

        // Internal staff note must NOT be visible in customer API detail response
        $complaintService->addComment($complaint, $admin, 'Internal warranty check passed', true);
        $complaintService->addComment($complaint, $techUser, 'Footage verified with store supervisor', false);

        Sanctum::actingAs($customerUser);
        $detailJson = $this->getJson("/api/v1/customer/complaints/{$complaint->id}")->assertOk()->json('data');
        $this->assertCount(1, $detailJson['comments']);
        $this->assertSame('Footage verified with store supervisor', $detailJson['comments'][0]['body']);

        // Customer confirms completion -> Completed, then Customer reopens -> Reopened
        $this->postJson("/api/v1/customer/complaints/{$complaint->id}/confirm-completion")
            ->assertOk()
            ->assertJsonPath('data.status', ComplaintStatus::Completed->value);

        $this->postJson("/api/v1/customer/complaints/{$complaint->id}/reopen", [
            'reason' => 'Playback freezes again after reboot.',
        ])->assertOk()
            ->assertJsonPath('data.status', ComplaintStatus::Reopened->value);

        // Admin dynamic category & service type creation + complaint filtering
        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'name' => 'Biometric Access',
                'description' => 'Door controllers and fingerprint readers',
            ])
            ->assertRedirect();

        $newCategory = ComplaintCategory::query()->where('name', 'Biometric Access')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.service-types.store'), [
                'category_id' => $newCategory->id,
                'name' => 'Door Lock Failure',
                'estimated_duration_minutes' => 90,
                'default_sla_hours' => 12,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('complaint_service_types', [
            'category_id' => $newCategory->id,
            'name' => 'Door Lock Failure',
        ]);

        // Admin edit category + service type + priority + cancel/reopen + filters
        $newServiceType = ComplaintServiceType::query()
            ->where('category_id', $newCategory->id)
            ->where('name', 'Door Lock Failure')
            ->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.categories.update', $newCategory), [
                'name' => 'Biometric & Door Access',
                'description' => 'Updated access control scope',
                'sort_order' => 5,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->put(route('admin.service-types.update', $newServiceType), [
                'category_id' => $newCategory->id,
                'name' => 'EM Lock Failure',
                'estimated_duration_minutes' => 120,
                'default_sla_hours' => 8,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('complaint_categories', ['id' => $newCategory->id, 'name' => 'Biometric & Door Access']);
        $this->assertDatabaseHas('complaint_service_types', ['id' => $newServiceType->id, 'name' => 'EM Lock Failure']);

        $urgentPriority = ComplaintPriority::query()->where('code', 'urgent')->firstOrFail();
        $this->actingAs($admin)
            ->patch(route('admin.complaints.priority', $complaint), ['priority_id' => $urgentPriority->id])
            ->assertRedirect();
        $this->assertSame($urgentPriority->id, $complaint->fresh()->priority_id);

        $this->actingAs($admin)
            ->post(route('admin.complaints.cancel', $complaint), ['reason' => 'Duplicate ticket consolidated'])
            ->assertRedirect();
        $this->assertSame(ComplaintStatus::Cancelled, $complaint->fresh()->current_status);

        $this->actingAs($admin)
            ->post(route('admin.complaints.reopen', $complaint), ['reason' => 'Customer requested escalation', 'is_open_for_acceptance' => true])
            ->assertRedirect();
        $this->assertSame(ComplaintStatus::Reopened, $complaint->fresh()->current_status);
        $this->assertTrue($complaint->fresh()->is_open_for_acceptance);

        $this->actingAs($admin)
            ->get(route('admin.complaints.index', [
                'status' => ComplaintStatus::Reopened->value,
                'category_id' => $complaint->category_id,
                'customer_id' => $complaint->customer_id,
                'date_from' => now()->toDateString(),
                'date_to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee($complaint->complaint_number);

        $this->actingAs($admin)
            ->get(route('admin.complaints.show', $complaint))
            ->assertOk()
            ->assertSee($complaint->title);

        $this->actingAs($admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Biometric &amp; Door Access', false);

        $this->actingAs($customerUser)
            ->get(route('customer.complaints.create'))
            ->assertOk()
            ->assertSee('Submit Complaint');

        $this->actingAs($techUser)
            ->get(route('technician.complaints.index'))
            ->assertOk()
            ->assertSee($complaint->complaint_number);

        $this->actingAs($techUser)
            ->get(route('technician.complaints.show', $complaint))
            ->assertOk()
            ->assertSee($complaint->title);
    }

    /**
     * @return array{0: User, 1: CustomerWorksite, 2: ComplaintCategory, 3: ComplaintServiceType, 4: ComplaintPriority}
     */
    private function makeCustomerFixture(): array
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();

        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-'.str_pad((string) $customerUser->id, 6, '0', STR_PAD_LEFT)]);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-'.str_pad((string) $customerUser->id, 6, '0', STR_PAD_LEFT),
            'site_name' => 'Branch Office '.$customerUser->id,
            'address_line_1' => '45 Station Rd',
        ]);

        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->where('code', 'normal')->firstOrFail();

        return [$customerUser, $worksite, $category, $serviceType, $priority];
    }

    /**
     * @return array{0: User, 1: Technician}
     */
    private function makeApprovedTechnicianFixture(
        string $employeeCode,
        TechnicianApprovalStatus $approval = TechnicianApprovalStatus::Approved
    ): array {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $techUser = User::factory()->withRole(UserRole::Technician)->create();
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => $employeeCode,
            'nic' => '1990'.random_int(10000000, 99999999),
            'address' => 'Colombo',
            'approval_status' => $approval,
            'approved_at' => $approval === TechnicianApprovalStatus::Approved ? now() : null,
            'is_available_for_dispatch' => true,
        ]);

        return [$techUser, $technician];
    }

    public function test_categories_page_auto_sort_order_optional_duration_sla_and_collapsible_service_types(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $expectedNext = ((int) (ComplaintCategory::query()->max('sort_order') ?? 0)) + 1;

        $this->actingAs($admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('value="'.$expectedNext.'"', false)
            ->assertSee('expanded: false', false)
            ->assertSee('chevron-down', false);

        // Creating category without sort_order auto-assigns max + 1
        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'name' => 'Access Control',
                'description' => 'Biometric & door controller faults.',
            ])
            ->assertRedirect();

        $category = ComplaintCategory::query()->where('name', 'Access Control')->firstOrFail();
        $this->assertSame($expectedNext, $category->sort_order);

        // Creating service type without duration or SLA succeeds with null values
        $this->actingAs($admin)
            ->post(route('admin.service-types.store'), [
                'category_id' => $category->id,
                'name' => 'Card Reader Fault',
            ])
            ->assertRedirect();

        $serviceType = ComplaintServiceType::query()
            ->where('category_id', $category->id)
            ->where('name', 'Card Reader Fault')
            ->firstOrFail();
        $this->assertNull($serviceType->estimated_duration_minutes);
        $this->assertNull($serviceType->default_sla_hours);

        // Updating service type with optional fields works both setting and clearing them
        $this->actingAs($admin)
            ->put(route('admin.service-types.update', $serviceType), [
                'category_id' => $category->id,
                'name' => 'Card Reader Fault',
                'estimated_duration_minutes' => 45,
                'default_sla_hours' => 12,
            ])
            ->assertRedirect();
        $serviceType->refresh();
        $this->assertSame(45, $serviceType->estimated_duration_minutes);
        $this->assertSame(12, $serviceType->default_sla_hours);

        $this->actingAs($admin)
            ->put(route('admin.service-types.update', $serviceType), [
                'category_id' => $category->id,
                'name' => 'Card Reader Fault',
                'estimated_duration_minutes' => '',
                'default_sla_hours' => '',
            ])
            ->assertRedirect();
        $serviceType->refresh();
        $this->assertNull($serviceType->estimated_duration_minutes);
        $this->assertNull($serviceType->default_sla_hours);
    }
}
