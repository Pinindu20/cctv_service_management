<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\Town;
use App\Models\User;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerAndWorksiteManagementTest extends TestCase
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

    public function test_admin_can_crud_customers_view_360_profile_and_customer_code_is_immutable(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        // Create customer via admin
        $this->actingAs($admin)->post(route('admin.customers.store'), [
            'name' => 'Lanka Logistics',
            'email' => 'ops@lankalogistics.lk',
            'phone' => '0772223344',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'customer_type' => 'business',
            'company_name' => 'Lanka Logistics Pvt Ltd',
            'billing_address' => 'Colombo 02',
            'is_active' => true,
            'mark_email_verified' => true,
        ])->assertRedirect();

        $customer = Customer::query()->firstOrFail();
        $this->assertSame('CUS-000001', $customer->customer_code);

        // Customer code cannot be changed after generation
        $this->expectException(DomainException::class);
        $customer->update(['customer_code' => 'CUS-999999']);
    }

    public function test_admin_customer_search_filter_edit_activation_and_history_views(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();

        $this->actingAs($admin)->post(route('admin.customers.store'), [
            'name' => 'Ceylon Tea Co',
            'email' => 'tea@ceylon.lk',
            'phone' => '0778889900',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'customer_type' => 'business',
            'company_name' => 'Ceylon Tea',
        ])->assertRedirect();

        $customer = Customer::query()->firstOrFail();

        // Update customer profile (code remains intact)
        $this->actingAs($admin)->put(route('admin.customers.update', $customer), [
            'name' => 'Ceylon Tea Exports',
            'email' => 'tea@ceylon.lk',
            'phone' => '0778889900',
            'customer_type' => 'business',
            'company_name' => 'Ceylon Tea Exports Ltd',
            'billing_address' => '12 Union Place',
        ])->assertRedirect(route('admin.customers.show', $customer));

        $this->assertSame('Ceylon Tea Exports', $customer->user->fresh()->name);
        $this->assertSame('CUS-000001', $customer->fresh()->customer_code);

        // Search & filter
        $this->actingAs($admin)
            ->get(route('admin.customers.index', ['search' => 'CUS-000001', 'customer_type' => 'business']))
            ->assertOk()
            ->assertSee('Ceylon Tea Exports');

        // Add worksite for customer via Admin
        $this->actingAs($admin)->post(route('admin.worksites.store'), [
            'customer_id' => $customer->id,
            'site_name' => 'Tea Warehouse',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'address_line_1' => '88 Baseline Road, Colombo',
            'contact_number' => '0112691234',
            'latitude' => 6.9270790,
            'longitude' => 79.8612440,
            'description' => '16-camera NVR site',
            'is_primary' => true,
        ])->assertRedirect();

        $worksite = CustomerWorksite::query()->firstOrFail();
        $this->assertSame('0112691234', $worksite->contact_number);
        $this->assertStringContainsString('6.927079', (string) $worksite->google_maps_link);

        // Customer 360 show page displays profile & stats
        $this->actingAs($admin)->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('Tea Warehouse')
            ->assertSee('CUS-000001');

        // Deactivate & reactivate
        $this->actingAs($admin)->patch(route('admin.customers.deactivate', $customer))->assertRedirect();
        $this->assertFalse($customer->user->fresh()->is_active);
        $this->actingAs($admin)->patch(route('admin.customers.activate', $customer))->assertRedirect();
        $this->assertTrue($customer->user->fresh()->is_active);
    }

    public function test_admin_district_and_town_management_and_town_filtering(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->actingAs($admin)->post(route('admin.districts.store'), [
            'name' => 'Matara',
            'code' => 'MTR',
        ])->assertRedirect();

        $matara = District::query()->where('name', 'Matara')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.towns.store'), [
            'district_id' => $matara->id,
            'name' => 'Weligama',
            'postal_code' => '81700',
        ])->assertRedirect();

        // Lookup API returns only towns belonging to Matara
        $this->getJson("/api/v1/districts/{$matara->id}/towns")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Weligama');

        // Cannot delete district while towns exist
        $this->actingAs($admin)->delete(route('admin.districts.destroy', $matara))
            ->assertRedirect()
            ->assertSessionHas('error');

        $town = Town::query()->where('name', 'Weligama')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.towns.destroy', $town))->assertRedirect();
        $this->actingAs($admin)->delete(route('admin.districts.destroy', $matara))->assertRedirect();
    }

    public function test_worksite_multiple_contacts_and_cross_customer_isolation(): void
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();

        $userA = User::factory()->withRole(UserRole::Customer)->create();
        $custA = Customer::query()->create(['user_id' => $userA->id, 'customer_code' => 'CUS-100001']);
        $siteA = CustomerWorksite::query()->create([
            'customer_id' => $custA->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-100001',
            'site_name' => 'Alpha Site',
            'address_line_1' => '1 Alpha St',
        ]);

        $userB = User::factory()->withRole(UserRole::Customer)->create();
        Customer::query()->create(['user_id' => $userB->id, 'customer_code' => 'CUS-100002']);

        // Customer A adds two contact persons via API & Web
        $this->actingAs($userA)->post(route('customer.worksites.contacts.store', $siteA), [
            'name' => 'Sunil Perera',
            'designation' => 'Security Lead',
            'phone' => '0771110001',
            'is_primary' => true,
        ])->assertRedirect();

        $this->actingAs($userA, 'sanctum')->postJson("/api/v1/customer/worksites/{$siteA->id}/contacts", [
            'name' => 'Amali Silva',
            'designation' => 'IT Coordinator',
            'phone' => '0771110002',
            'is_primary' => true,
        ])->assertCreated();

        $contacts = CustomerContact::query()->where('worksite_id', $siteA->id)->get();
        $this->assertCount(2, $contacts);
        $this->assertCount(1, $contacts->where('is_primary', true));

        // Customer B cannot add or view contacts on Customer A's worksite
        $this->actingAs($userB, 'sanctum')
            ->getJson("/api/v1/customer/worksites/{$siteA->id}/contacts")
            ->assertForbidden();
    }

    public function test_customer_portal_pages_and_api_endpoints_for_complaints_appointments_notifications_and_feedback(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-200001']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-200001',
            'site_name' => 'Portal Test Site',
            'address_line_1' => '55 Galle Road',
        ]);

        $techUser = User::factory()->withRole(UserRole::Technician)->create(['name' => 'Nuwan Tech']);
        $tech = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-200001',
            'nic' => '199112345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
        ]);

        $resolvedComplaint = Complaint::query()->create([
            'complaint_number' => 'CMP-2026-000101',
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'reported_by_user_id' => $customerUser->id,
            'title' => 'NVR Offline',
            'description' => 'Power failure on NVR',
            'current_status' => ComplaintStatus::Resolved,
            'resolved_at' => now(),
        ]);

        $visit = ServiceVisit::query()->create([
            'visit_number' => 'VST-2026-000101',
            'visit_type' => 'complaint',
            'complaint_id' => $resolvedComplaint->id,
            'worksite_id' => $worksite->id,
            'technician_id' => $tech->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now()->subHours(3),
            'scheduled_end_at' => now()->subHours(2),
            'status' => ServiceVisitStatus::Completed,
            'completed_at' => now()->subHours(2),
        ]);

        ServiceReport::query()->create([
            'report_number' => 'SR-2026-000101',
            'service_visit_id' => $visit->id,
            'technician_id' => $tech->id,
            'technician_name_snapshot' => $techUser->name,
            'work_performed' => 'Replaced NVR adapter.',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now()->subHours(2),
        ]);

        $notifId = (string) Str::uuid();
        DatabaseNotification::query()->create([
            'id' => $notifId,
            'type' => 'App\\Notifications\\ComplaintResolved',
            'notifiable_type' => User::class,
            'notifiable_id' => $customerUser->id,
            'data' => ['title' => 'Complaint Resolved', 'message' => 'Your ticket CMP-2026-000101 has been resolved.'],
        ]);

        // Web portal pages
        $this->actingAs($customerUser)->get(route('customer.dashboard'))->assertOk()->assertSee('CUS-200001');
        $this->actingAs($customerUser)->get(route('customer.complaints.index'))->assertOk()->assertSee('CMP-2026-000101');
        $this->actingAs($customerUser)->get(route('customer.appointments.index'))->assertOk()->assertSee('VST-2026-000101');
        $this->actingAs($customerUser)->get(route('customer.notifications.index'))->assertOk()->assertSee('Complaint Resolved');
        $this->actingAs($customerUser)->get(route('customer.feedback.index'))->assertOk()->assertSee('CMP-2026-000101');

        // API endpoints
        $this->actingAs($customerUser, 'sanctum')->getJson('/api/v1/customer/dashboard')
            ->assertOk()
            ->assertJsonPath('data.unread_notifications', 1)
            ->assertJsonPath('data.pending_feedback_count', 1);

        $this->actingAs($customerUser, 'sanctum')->patchJson("/api/v1/notifications/{$notifId}/read")
            ->assertOk()
            ->assertJsonPath('data.read', true);

        $this->actingAs($customerUser, 'sanctum')->postJson("/api/v1/customer/complaints/{$resolvedComplaint->id}/feedback", [
            'rating' => 5,
            'technician_rating' => 5,
            'comments' => 'Quick and clean service!',
        ])->assertCreated()->assertJsonPath('data.rating', 5);

        // Duplicate feedback blocked
        $this->actingAs($customerUser, 'sanctum')->postJson("/api/v1/customer/complaints/{$resolvedComplaint->id}/feedback", [
            'rating' => 4,
        ])->assertStatus(422)->assertJsonPath('error_code', 'FEEDBACK_ALREADY_SUBMITTED');
    }
}
