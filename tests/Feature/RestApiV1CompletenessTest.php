<?php

namespace Tests\Feature;

use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Enums\UserRole;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\District;
use App\Models\TechnicianPosition;
use App\Models\User;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RestApiV1CompletenessTest extends TestCase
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

    public function test_api_standard_error_envelopes_for_401_403_404_and_422(): void
    {
        // 401 Unauthenticated
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        // 422 Validation error
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['errors' => ['identifier', 'password']]);

        // 403 Forbidden (customer hitting technician & admin routes) + 404 Not Found
        $customer = User::factory()->withRole(UserRole::Customer)->create();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/technician/dashboard')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'FORBIDDEN');

        $this->getJson('/api/v1/admin/technicians/live-locations')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'FORBIDDEN');

        $this->getJson('/api/v1/customer/complaints/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', 'NOT_FOUND');
    }

    public function test_authentication_lifecycle_endpoints(): void
    {
        Notification::fake();

        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        // Register Customer
        $custReg = $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Flutter Customer',
            'email' => 'flutter.cust@example.com',
            'phone' => '0771112233',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'device_name' => 'flutter-android',
        ]);
        $custReg->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.customer_profile.customer_code', 'CUS-000001')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user']]);

        $token = $custReg->json('data.token');

        // GET /auth/me using Bearer token
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'flutter.cust@example.com');

        // POST /auth/logout revokes token
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Register Technician
        $this->postJson('/api/v1/auth/register/technician', [
            'name' => 'Flutter Tech',
            'email' => 'flutter.tech@example.com',
            'nic' => '199312345678',
            'phone' => '0774445566',
            'address' => '10 Station Rd',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'position_id' => $position->id,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertCreated()
            ->assertJsonPath('data.user.technician_profile.approval_status', 'pending');

        // Login
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'flutter.cust@example.com',
            'password' => 'StrongPass123!',
        ])->assertOk()
            ->assertJsonPath('data.user.email', 'flutter.cust@example.com');

        // Forgot & Reset password
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'flutter.cust@example.com',
        ])->assertOk();

        $custUser = User::query()->where('email', 'flutter.cust@example.com')->firstOrFail();
        $resetToken = Password::createToken($custUser);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $resetToken,
            'email' => 'flutter.cust@example.com',
            'password' => 'UpdatedPass123!',
            'password_confirmation' => 'UpdatedPass123!',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'flutter.cust@example.com',
            'password' => 'UpdatedPass123!',
        ])->assertOk();
    }

    public function test_complete_customer_technician_location_and_notification_rest_workflow(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->where('code', 'high')->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create();

        // 1. Register & Verify Customer & Technician via API
        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Kamal Silva',
            'email' => 'kamal@example.com',
            'phone' => '0772223344',
            'password' => 'Pass12345!',
            'password_confirmation' => 'Pass12345!',
        ])->assertCreated();
        $customerUser = User::query()->where('email', 'kamal@example.com')->firstOrFail();
        $customerUser->markEmailAsVerified();

        $this->postJson('/api/v1/auth/register/technician', [
            'name' => 'Saman Kumara',
            'email' => 'saman@example.com',
            'nic' => '199012345679',
            'phone' => '0778889900',
            'address' => '45 Lake Rd',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'position_id' => $position->id,
            'password' => 'Pass12345!',
            'password_confirmation' => 'Pass12345!',
        ])->assertCreated();
        $techUser = User::query()->where('email', 'saman@example.com')->firstOrFail();
        $techUser->markEmailAsVerified();
        $techUser->technicianProfile->update([
            'approval_status' => TechnicianApprovalStatus::Approved,
            'duty_status' => TechnicianDutyStatus::Available,
            'approved_at' => now($tz),
            'is_available_for_dispatch' => true,
        ]);

        // 2. Customer Dashboard, Profile & Worksites CRUD
        Sanctum::actingAs($customerUser);

        $this->getJson('/api/v1/customer/dashboard')->assertOk();
        $this->getJson('/api/v1/customer/profile')->assertOk()->assertJsonPath('data.email', 'kamal@example.com');
        $this->putJson('/api/v1/customer/profile', [
            'name' => 'Kamal Silva Updated',
            'email' => 'kamal@example.com',
            'phone' => '0772223344',
            'company_name' => 'Silva CCTV Ltd',
        ])->assertOk()->assertJsonPath('data.name', 'Kamal Silva Updated');

        $wsCreate = $this->postJson('/api/v1/customer/worksites', [
            'site_name' => 'Primary Depot',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'address_line_1' => '12 Harbor St',
            'latitude' => 6.9271,
            'longitude' => 79.8612,
        ])->assertCreated();
        $worksiteId = $wsCreate->json('data.id');

        $wsDisposable = $this->postJson('/api/v1/customer/worksites', [
            'site_name' => 'Temp Annex',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'address_line_1' => '99 Side Ln',
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/v1/customer/worksites')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/customer/worksites/{$worksiteId}")->assertOk()->assertJsonPath('data.site_name', 'Primary Depot');
        $this->putJson("/api/v1/customer/worksites/{$worksiteId}", [
            'site_name' => 'Primary Depot HQ',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'address_line_1' => '12 Harbor St',
        ])->assertOk()->assertJsonPath('data.site_name', 'Primary Depot HQ');
        $this->deleteJson("/api/v1/customer/worksites/{$wsDisposable}")->assertOk();

        // 3. Customer Complaints CRUD
        $cmpCreate = $this->postJson('/api/v1/customer/complaints', [
            'worksite_id' => $worksiteId,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'NVR Storage Error',
            'description' => 'HDD array reports SMART failure on NVR bay 1.',
            'source_channel' => 'flutter_app',
            'is_open_for_acceptance' => true,
        ])->assertCreated();
        $complaintId = $cmpCreate->json('data.id');

        $this->getJson('/api/v1/customer/complaints')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/customer/complaints/{$complaintId}")->assertOk()->assertJsonPath('data.title', 'NVR Storage Error');

        // 4. Technician Dashboard, Profile, Availability, Available Complaints, Accept & Proposal
        Sanctum::actingAs($techUser);

        $this->getJson('/api/v1/technician/dashboard')->assertOk()->assertJsonStructure(['data' => ['technician', 'metrics', 'tracking_status', 'upcoming_jobs']]);
        $this->getJson('/api/v1/technician/profile')->assertOk()->assertJsonPath('data.email', 'saman@example.com');
        $this->putJson('/api/v1/technician/profile', [
            'name' => 'Saman Kumara Senior',
            'email' => 'saman@example.com',
            'phone' => '0778889900',
            'address' => '45 Lake Rd Updated',
            'district_id' => $district->id,
            'town_id' => $town->id,
        ])->assertOk()->assertJsonPath('data.name', 'Saman Kumara Senior');
        $this->getJson('/api/v1/technician/availability')->assertOk();

        $this->getJson('/api/v1/technician/complaints/available')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/technician/complaints/{$complaintId}/accept")->assertOk();
        $this->getJson('/api/v1/technician/complaints/assigned')->assertOk()->assertJsonCount(1, 'data');

        $visitDate = now($tz)->addDay()->toDateString();
        $this->postJson("/api/v1/technician/complaints/{$complaintId}/appointment-proposals", [
            'appointment_date' => $visitDate,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'work_plan' => 'Inspect NVR bay and SMART status.',
        ])->assertCreated();

        // 5. Customer Unified Appointment Response (Reject 1st, Accept 2nd)
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/complaints/{$complaintId}/appointment-response", [
            'action' => 'reject',
            'rejection_reason' => 'Warehouse locked before 11 AM.',
        ])->assertOk();

        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/complaints/{$complaintId}/appointment-proposals", [
            'appointment_date' => $visitDate,
            'start_time' => '13:00',
            'end_time' => '15:00',
            'work_plan' => 'Replace failed NVR HDD.',
        ])->assertCreated();

        Sanctum::actingAs($customerUser);
        $acceptResp = $this->postJson("/api/v1/customer/complaints/{$complaintId}/appointment-response", [
            'action' => 'accept',
        ])->assertOk();
        $visitId = $acceptResp->json('data.appointment.id');

        // 6. Technician Job Execution + Location APIs + Customer/Admin Location Checks
        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/jobs/{$visitId}/on-the-way")->assertOk();

        $sessionResp = $this->postJson('/api/v1/technician/location/start-session', [
            'service_visit_id' => $visitId,
            'session_type' => 'en_route',
            'latitude' => 6.9271,
            'longitude' => 79.8612,
        ])->assertCreated();
        $sessionId = $sessionResp->json('data.id');

        $this->postJson('/api/v1/technician/location/update', [
            'location_session_id' => $sessionId,
            'latitude' => 6.9295,
            'longitude' => 79.8590,
            'accuracy_m' => 10.0,
        ])->assertOk();

        // Admin views live locations via Prompt 14 route
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/technicians/live-locations')
            ->assertOk()
            ->assertJsonPath('data.counts.live', 1);

        // Owning customer views assigned technician location via Prompt 14 route
        Sanctum::actingAs($customerUser);
        $this->getJson("/api/v1/customer/complaints/{$complaintId}/technician-location")
            ->assertOk()
            ->assertJsonPath('data.tracking_active', true);

        // Technician completes job execution lifecycle
        Sanctum::actingAs($techUser);
        $this->postJson("/api/v1/technician/jobs/{$visitId}/arrived", [
            'latitude' => 6.9271,
            'longitude' => 79.8612,
        ])->assertOk();
        $this->postJson("/api/v1/technician/jobs/{$visitId}/start")->assertOk();
        $this->postJson("/api/v1/technician/jobs/{$visitId}/complete", [
            'work_performed' => 'Replaced 4TB surveillance HDD and rebuilt array.',
            'resolution_outcome' => 'resolved',
        ])->assertCreated();

        // Test explicit Location End-Session endpoint with a shift session
        $shiftSessionId = $this->postJson('/api/v1/technician/location/start-session', [
            'session_type' => 'shift',
            'latitude' => 6.9300,
            'longitude' => 79.8600,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/v1/technician/location/end-session', [
            'location_session_id' => $shiftSessionId,
            'latitude' => 6.9310,
            'longitude' => 79.8610,
        ])->assertOk()->assertJsonPath('data.status', 'ended');

        // 7. Customer Unified Completion Confirmation + Feedback
        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/complaints/{$complaintId}/completion-confirmation", [
            'action' => 'confirm',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->postJson("/api/v1/customer/complaints/{$complaintId}/feedback", [
            'rating' => 5,
            'technician_rating' => 5,
            'comments' => 'Great work!',
        ])->assertCreated();

        // 8. Notification & Push Device APIs (Exact Prompt 14 paths)
        $this->postJson('/api/v1/devices/register', [
            'token' => 'flutter-fcm-token-1234567890',
            'platform' => 'android',
            'device_id' => 'pixel-9',
        ])->assertCreated();

        $notifList = $this->getJson('/api/v1/notifications')->assertOk();
        $firstNotificationId = $notifList->json('data.0.id');
        $this->assertNotNull($firstNotificationId);

        $this->postJson("/api/v1/notifications/{$firstNotificationId}/read")->assertOk();
        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->deleteJson('/api/v1/devices/unregister', [
            'token' => 'flutter-fcm-token-1234567890',
        ])->assertOk();
    }
}
