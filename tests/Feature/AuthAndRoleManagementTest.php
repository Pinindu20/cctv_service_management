<?php

namespace Tests\Feature;

use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\Town;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthAndRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            GeoLocationSeeder::class,
            TechnicianPositionSeeder::class,
        ]);
    }

    public function test_exactly_three_primary_roles_are_seeded(): void
    {
        $roles = Role::query()->orderBy('name')->pluck('name')->all();

        $this->assertSame(['admin', 'customer', 'technician'], $roles);
    }

    public function test_admin_seeder_reads_env_and_is_idempotent(): void
    {
        config()->set('service_management.admin', [
            'name' => 'Initial Admin',
            'email' => 'initial.admin@example.com',
            'password' => 'StrongPass123!',
        ]);

        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $admins = User::query()->where('email', 'initial.admin@example.com')->get();
        $this->assertCount(1, $admins);
        $this->assertTrue($admins->first()->isAdmin());
        $this->assertTrue($admins->first()->hasVerifiedEmail());
    }

    public function test_customer_registration_creates_profile_sequential_code_and_unverified_account(): void
    {
        Notification::fake();

        $response = $this->post(route('register.customer.store'), [
            'name' => 'Nimal Fernando',
            'email' => 'nimal@example.com',
            'phone' => '0771112233',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
        ]);

        $response->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'nimal@example.com')->firstOrFail();
        $this->assertTrue($user->isCustomer());
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame('CUS-000001', $user->customerProfile->customer_code);
        Notification::assertSentTo($user, VerifyEmail::class);

        // Second customer via API gets CUS-000002
        $apiResponse = $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Kamal Silva',
            'email' => 'kamal@example.com',
            'phone' => '0774445566',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'device_name' => 'FlutterAndroid',
        ]);

        $apiResponse->assertCreated()
            ->assertJsonPath('data.user.customer_profile.customer_code', 'CUS-000002');
    }

    public function test_customer_can_manage_multiple_worksites_and_cannot_access_other_customers_records(): void
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();

        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Customer One',
            'email' => 'c1@example.com',
            'phone' => '0771000001',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
        ])->assertCreated();

        $customerOne = User::query()->where('email', 'c1@example.com')->firstOrFail();
        $customerOne->markEmailAsVerified();

        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Customer Two',
            'email' => 'c2@example.com',
            'phone' => '0771000002',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
        ])->assertCreated();

        $customerTwo = User::query()->where('email', 'c2@example.com')->firstOrFail();
        $customerTwo->markEmailAsVerified();

        // Customer One creates two worksites via web
        $this->actingAs($customerOne)->post(route('customer.worksites.store'), [
            'site_name' => 'Head Office',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'address_line_1' => '100 Galle Road',
            'is_primary' => true,
        ])->assertRedirect();

        $this->actingAs($customerOne)->post(route('customer.worksites.store'), [
            'site_name' => 'Warehouse B',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'address_line_1' => '250 Kandy Road',
            'is_primary' => false,
        ])->assertRedirect();

        $this->assertCount(2, $customerOne->customerProfile->worksites);

        $site = CustomerWorksite::query()->firstOrFail();

        // Customer Two cannot view/edit/delete Customer One's worksite
        $this->actingAs($customerTwo)
            ->get(route('customer.worksites.edit', $site))
            ->assertForbidden();

        $this->actingAs($customerTwo, 'sanctum')
            ->getJson("/api/v1/customer/worksites/{$site->id}")
            ->assertForbidden();
    }

    public function test_technician_registration_is_pending_and_blocked_until_admin_approves(): void
    {
        Notification::fake();

        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $response = $this->post(route('register.technician.store'), [
            'name' => 'Ruwan Jayasinghe',
            'email' => 'ruwan@example.com',
            'nic' => '199412345678',
            'phone' => '0779876543',
            'address' => '45 Lake Drive, Colombo',
            'district_id' => $district->id,
            'town_id' => $town->id,
            'registration_number' => 'NVQ-4-9981',
            'position_id' => $position->id,
            'password' => 'TechPass123',
            'password_confirmation' => 'TechPass123',
        ]);

        $response->assertRedirect(route('verification.notice'));

        $techUser = User::query()->where('email', 'ruwan@example.com')->firstOrFail();
        $techProfile = $techUser->technicianProfile;

        $this->assertTrue($techUser->isTechnician());
        $this->assertSame(TechnicianApprovalStatus::Pending, $techProfile->approval_status);
        $this->assertSame('TECH-000001', $techProfile->employee_code);

        $techUser->markEmailAsVerified();

        // Pending technician can view dashboard but cannot access approved-technician routes
        $this->actingAs($techUser)->get(route('technician.dashboard'))->assertOk()->assertSee('Pending Administrator Approval');
        $this->actingAs($techUser, 'sanctum')->getJson('/api/v1/technician/status')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'TECHNICIAN_NOT_APPROVED');

        // Admin approves technician
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $this->actingAs($admin)
            ->patch(route('admin.technicians.approve', $techProfile))
            ->assertRedirect();

        $this->assertSame(TechnicianApprovalStatus::Approved, $techProfile->fresh()->approval_status);

        // Now technician can access operational route
        $this->actingAs($techUser->fresh(), 'sanctum')
            ->getJson('/api/v1/technician/status')
            ->assertOk()
            ->assertJsonPath('data.approved', true);
    }

    public function test_role_based_login_redirects_and_email_verification_flow(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create([
            'email' => 'boss@example.com',
            'password' => 'Secret1234',
        ]);

        $this->post(route('login.store'), [
            'identifier' => 'boss@example.com',
            'password' => 'Secret1234',
        ])->assertRedirect(route('admin.dashboard'));

        $this->post(route('logout'))->assertRedirect(route('login'));

        $unverifiedCustomer = User::factory()->withRole(UserRole::Customer)->unverified()->create([
            'phone' => '0775551122',
            'password' => 'Secret1234',
        ]);

        // Mobile login works and redirects unverified user to verification notice
        $this->post(route('login.store'), [
            'identifier' => '0775551122',
            'password' => 'Secret1234',
        ])->assertRedirect(route('verification.notice'));

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $unverifiedCustomer->id, 'hash' => sha1($unverifiedCustomer->getEmailForVerification())]
        );

        $this->actingAs($unverifiedCustomer)->get($verifyUrl)
            ->assertRedirect(route('customer.dashboard'));

        $this->assertTrue($unverifiedCustomer->fresh()->hasVerifiedEmail());
    }

    public function test_password_reset_change_password_and_profile_management(): void
    {
        $user = User::factory()->withRole(UserRole::Customer)->create([
            'email' => 'profile@example.com',
            'password' => 'InitialPass123',
        ]);
        $user->customerProfile()->create([
            'customer_code' => 'CUS-900001',
            'customer_type' => 'individual',
        ]);

        // Change password
        $this->actingAs($user)->put(route('profile.password'), [
            'current_password' => 'InitialPass123',
            'password' => 'UpdatedPass456',
            'password_confirmation' => 'UpdatedPass456',
        ])->assertRedirect();

        // Update profile
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Updated Name',
            'email' => 'profile@example.com',
            'phone' => '0779990001',
            'customer_type' => 'business',
            'company_name' => 'Apex Security Ltd',
            'billing_address' => 'Colombo 03',
        ])->assertRedirect();

        $this->assertSame('Updated Name', $user->fresh()->name);
        $this->assertSame('Apex Security Ltd', $user->customerProfile->fresh()->company_name);

        // Password reset flow
        $token = Password::broker()->createToken($user->fresh());
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'profile@example.com',
            'password' => 'ResetPass789',
            'password_confirmation' => 'ResetPass789',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'profile@example.com',
            'password' => 'ResetPass789',
        ])->assertOk();
    }

    public function test_admin_can_deactivate_and_reactivate_user_and_revokes_tokens(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $customer = User::factory()->withRole(UserRole::Customer)->create();
        $token = $customer->createToken('mobile')->plainTextToken;

        // Customer cannot access admin users index
        $this->actingAs($customer)->get(route('admin.users.index'))->assertForbidden();

        // Admin deactivates customer
        $this->actingAs($admin)->patch(route('admin.users.deactivate', $customer))->assertRedirect();

        $this->assertFalse($customer->fresh()->is_active);
        $this->assertCount(0, $customer->tokens()->get());

        // Clear the admin web session from the test process before simulating mobile Bearer token call
        auth('web')->logout();
        $this->flushSession();

        // Deactivated token fails
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();

        // Login blocked for deactivated user
        $this->postJson('/api/v1/auth/login', [
            'identifier' => $customer->email,
            'password' => 'Password123!',
        ])->assertForbidden()->assertJsonPath('error_code', 'ACCOUNT_INACTIVE');

        // Admin reactivates customer
        $this->actingAs($admin)->patch(route('admin.users.activate', $customer))->assertRedirect();
        $this->assertTrue($customer->fresh()->is_active);
    }
}
