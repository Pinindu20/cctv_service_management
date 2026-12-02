<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Models\Complaint;
use App\Models\ComplaintAssignment;
use App\Models\ComplaintAttachment;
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
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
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

    public function test_idor_isolation_between_customers_and_technicians_is_strictly_enforced(): void
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $custUserA = User::factory()->withRole(UserRole::Customer)->create();
        $custA = Customer::query()->create(['user_id' => $custUserA->id, 'customer_code' => 'CUS-000001']);
        $worksiteA = CustomerWorksite::query()->create([
            'customer_id' => $custA->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Customer A Vault',
            'address_line_1' => '10 A Rd',
        ]);

        $custUserB = User::factory()->withRole(UserRole::Customer)->create();
        Customer::query()->create(['user_id' => $custUserB->id, 'customer_code' => 'CUS-000002']);

        $complaintA = Complaint::query()->create([
            'complaint_number' => 'CMP-000001',
            'customer_id' => $custA->id,
            'reported_by_user_id' => $custUserA->id,
            'worksite_id' => $worksiteA->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Customer A Camera Issue',
            'description' => 'Confidential branch issue.',
            'current_status' => ComplaintStatus::Scheduled,
            'is_open_for_acceptance' => false,
        ]);

        $techUserA = User::factory()->withRole(UserRole::Technician)->create();
        $techA = Technician::query()->create([
            'user_id' => $techUserA->id,
            'employee_code' => 'TECH-000001',
            'nic' => '199012345671',
            'address' => 'Colombo',
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now(),
            'is_available_for_dispatch' => true,
        ]);

        $techUserB = User::factory()->withRole(UserRole::Technician)->create();
        Technician::query()->create([
            'user_id' => $techUserB->id,
            'employee_code' => 'TECH-000002',
            'nic' => '199012345672',
            'address' => 'Kandy',
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => now(),
            'is_available_for_dispatch' => true,
        ]);

        $unapprovedTechUser = User::factory()->withRole(UserRole::Technician)->create();
        Technician::query()->create([
            'user_id' => $unapprovedTechUser->id,
            'employee_code' => 'TECH-000003',
            'nic' => '199012345673',
            'address' => 'Galle',
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'approval_status' => TechnicianApprovalStatus::Pending,
        ]);

        ComplaintAssignment::query()->create([
            'complaint_id' => $complaintA->id,
            'technician_id' => $techA->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        $visitA = ServiceVisit::query()->create([
            'visit_number' => 'VIS-000001',
            'visit_type' => 'complaint',
            'complaint_id' => $complaintA->id,
            'worksite_id' => $worksiteA->id,
            'technician_id' => $techA->id,
            'scheduled_by_user_id' => $techUserA->id,
            'scheduled_start_at' => now()->addHour(),
            'scheduled_end_at' => now()->addHours(2),
            'status' => ServiceVisitStatus::Scheduled,
        ]);

        // Customer B IDOR probes on Customer A resources
        Sanctum::actingAs($custUserB);
        $this->getJson("/api/v1/customer/worksites/{$worksiteA->id}")->assertForbidden();
        $this->deleteJson("/api/v1/customer/worksites/{$worksiteA->id}")->assertForbidden();
        $this->getJson("/api/v1/worksites/{$worksiteA->id}/assets")->assertForbidden();
        $this->getJson("/api/v1/customer/complaints/{$complaintA->id}")->assertForbidden();
        $this->getJson("/api/v1/customer/complaints/{$complaintA->id}/technician-location")->assertForbidden();
        $this->postJson('/api/v1/customer/complaints', [
            'worksite_id' => $worksiteA->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Cross Customer Probe',
            'description' => 'Attempting to attach complaint to another customer site.',
        ])->assertUnprocessable()->assertJsonPath('error_code', 'INVALID_WORKSITE');

        // Unassigned Technician B cannot inspect or run Technician A's visit
        Sanctum::actingAs($techUserB);
        $this->getJson("/api/v1/technician/visits/{$visitA->id}")->assertForbidden();
        $this->postJson("/api/v1/technician/jobs/{$visitA->id}/on-the-way")->assertForbidden();
        $this->postJson("/api/v1/technician/complaints/{$complaintA->id}/accept")->assertForbidden();

        // Pending Technician cannot access approved-technician operations
        Sanctum::actingAs($unapprovedTechUser);
        $this->getJson('/api/v1/technician/dashboard')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'TECHNICIAN_NOT_APPROVED');
        $this->postJson('/api/v1/technician/location/start-session', [
            'session_type' => 'shift',
        ])->assertForbidden()->assertJsonPath('error_code', 'TECHNICIAN_NOT_APPROVED');
    }

    public function test_file_upload_security_private_storage_and_attachment_isolation(): void
    {
        Storage::fake('private');

        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $custUser = User::factory()->withRole(UserRole::Customer)->create();
        $cust = Customer::query()->create(['user_id' => $custUser->id, 'customer_code' => 'CUS-000001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $cust->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Test Site',
            'address_line_1' => '1 Main St',
        ]);

        Sanctum::actingAs($custUser);

        // Executable PHP payload must be blocked by upload validation
        $maliciousFile = UploadedFile::fake()->create('shell.php', 50, 'application/x-php');
        $this->post('/api/v1/customer/complaints', [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Malicious Upload Attempt',
            'description' => 'Should fail MIME validation cleanly.',
            'attachments' => [$maliciousFile],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        // Valid image is stored safely on private disk
        $validImage = UploadedFile::fake()->image('camera.jpg', 320, 240);
        $resp = $this->post('/api/v1/customer/complaints', [
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Valid Upload',
            'description' => 'Camera feed snapshot attached securely.',
            'attachments' => [$validImage],
        ], ['Accept' => 'application/json'])->assertCreated();

        $attachment = ComplaintAttachment::query()->firstOrFail();
        $this->assertSame('private', $attachment->disk);
        $this->assertNotEquals('camera.jpg', basename($attachment->file_path));
        Storage::disk('private')->assertExists($attachment->file_path);

        // Unrelated user cannot download attachment
        $stranger = User::factory()->withRole(UserRole::Customer)->create();
        Customer::query()->create(['user_id' => $stranger->id, 'customer_code' => 'CUS-000002']);
        Sanctum::actingAs($stranger);

        $complaintId = $resp->json('data.id');
        $this->getJson("/api/v1/complaints/{$complaintId}/attachments/{$attachment->id}/download")
            ->assertForbidden();
    }

    public function test_login_rate_limiting_and_sql_injection_xss_protection(): void
    {
        $user = User::factory()->withRole(UserRole::Customer)->create([
            'email' => 'ratecheck@example.com',
        ]);
        $customer = Customer::query()->create(['user_id' => $user->id, 'customer_code' => 'CUS-000001']);
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Safe Site',
            'address_line_1' => '1 Safe Ave',
        ]);

        // XSS payload in Complaint title rendered safely escaped in Blade
        $xssTitle = "<script>alert('xss')</script> Camera Issue";
        Complaint::query()->create([
            'complaint_number' => 'CMP-000001',
            'customer_id' => $customer->id,
            'reported_by_user_id' => $user->id,
            'worksite_id' => $worksite->id,
            'category_id' => ComplaintCategory::query()->firstOrFail()->id,
            'service_type_id' => ComplaintServiceType::query()->firstOrFail()->id,
            'priority_id' => ComplaintPriority::query()->firstOrFail()->id,
            'title' => $xssTitle,
            'description' => 'XSS check.',
            'current_status' => ComplaintStatus::Submitted,
        ]);

        $response = $this->actingAs($user)
            ->get(route('customer.complaints.index', ['search' => "' OR '1'='1'; --"]));
        $response->assertOk();

        $cleanResponse = $this->actingAs($user)->get(route('customer.complaints.index'));
        $cleanResponse->assertOk()
            ->assertDontSee("<script>alert('xss')</script>", false)
            ->assertSee('&lt;script&gt;', false);

        // API login rate limit (5/min)
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'identifier' => 'ratecheck@example.com',
                'password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'ratecheck@example.com',
            'password' => 'wrong-password',
        ])->assertTooManyRequests()->assertJsonPath('error_code', 'RATE_LIMITED');
    }

    public function test_private_broadcast_channel_authorization_callbacks(): void
    {
        $channels = Broadcast::getChannels();
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $custUserA = User::factory()->withRole(UserRole::Customer)->create();
        $custA = Customer::query()->create(['user_id' => $custUserA->id, 'customer_code' => 'CUS-000001']);
        $custUserB = User::factory()->withRole(UserRole::Customer)->create();
        Customer::query()->create(['user_id' => $custUserB->id, 'customer_code' => 'CUS-000002']);

        $district = District::query()->firstOrFail();
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $custA->id,
            'district_id' => $district->id,
            'town_id' => $district->towns()->firstOrFail()->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Site A',
            'address_line_1' => '1 Rd',
        ]);

        $complaint = Complaint::query()->create([
            'complaint_number' => 'CMP-000001',
            'customer_id' => $custA->id,
            'reported_by_user_id' => $custUserA->id,
            'worksite_id' => $worksite->id,
            'category_id' => ComplaintCategory::query()->firstOrFail()->id,
            'service_type_id' => ComplaintServiceType::query()->firstOrFail()->id,
            'priority_id' => ComplaintPriority::query()->firstOrFail()->id,
            'title' => 'Broadcast Test',
            'description' => 'Channel auth.',
            'current_status' => ComplaintStatus::Submitted,
        ]);

        $this->assertTrue($channels['admin.technician-locations']($admin));
        $this->assertFalse($channels['admin.technician-locations']($custUserA));
        $this->assertFalse($channels['customer.complaint.{complaintId}']($custUserB, $complaint->id));
        $this->assertFalse($channels['customer.complaint.{complaintId}']($admin, $complaint->id));
        // Customer A is also blocked from tracking channel while complaint has no active en-route/on-site visit
        $this->assertFalse($channels['customer.complaint.{complaintId}']($custUserA, $complaint->id));
        $this->assertTrue($channels['App.Models.User.{id}']($custUserA, $custUserA->id));
        $this->assertFalse($channels['App.Models.User.{id}']($custUserB, $custUserA->id));
    }
}
