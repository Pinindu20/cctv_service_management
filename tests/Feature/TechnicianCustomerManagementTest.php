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
use App\Models\CustomerInvoice;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use Database\Seeders\CompanyDetailSeeder;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\ExpenseSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianCustomerManagementTest extends TestCase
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
            ExpenseSeeder::class,
            CompanyDetailSeeder::class,
        ]);
    }

    private function createTechnician(string $code, TechnicianApprovalStatus $status): array
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();

        $user = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true]);
        $profile = Technician::query()->create([
            'user_id' => $user->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => $code,
            'nic' => '199'.random_int(100000000, 999999999),
            'address' => 'Colombo',
            'approval_status' => $status,
            'approved_at' => $status === TechnicianApprovalStatus::Approved ? now() : null,
            'is_available_for_dispatch' => true,
        ]);

        return [$user, $profile];
    }

    private function createInvoiceForCustomer(User $admin, Customer $customer, Technician $otherTech, float $amount): CustomerInvoice
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-'.random_int(100000, 999999),
            'site_name' => 'Main Branch',
            'address_line_1' => '12 Main Rd',
            'contact_number' => '0770001122',
        ]);

        $complaint = Complaint::query()->create([
            'complaint_number' => 'CMP-'.random_int(100000, 999999),
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'reported_by_user_id' => $customer->user_id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Camera issue',
            'description' => 'Offline camera.',
            'current_status' => ComplaintStatus::Completed,
        ]);

        $visit = ServiceVisit::query()->create([
            'visit_number' => 'VST-'.random_int(100000, 999999),
            'complaint_id' => $complaint->id,
            'technician_id' => $otherTech->id,
            'worksite_id' => $worksite->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now()->subHour(),
            'scheduled_end_at' => now(),
            'status' => ServiceVisitStatus::Completed,
        ]);

        $report = ServiceReport::query()->create([
            'report_number' => 'RPT-'.random_int(100000, 999999),
            'service_visit_id' => $visit->id,
            'technician_id' => $otherTech->id,
            'technician_name_snapshot' => $otherTech->user->name,
            'problem_description' => 'Offline camera.',
            'work_performed' => 'Replaced power supply.',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now(),
            'billing_document_type' => 'invoice',
            'billing_document_number' => 'INV-000777',
            'billing_document_generated_at' => now(),
            'invoice_number' => 'INV-000777',
            'invoice_generated_at' => now(),
        ]);

        return CustomerInvoice::query()->create([
            'customer_id' => $customer->id,
            'service_report_id' => $report->id,
            'service_visit_id' => $visit->id,
            'complaint_id' => $complaint->id,
            'invoice_number' => 'INV-000777',
            'invoice_amount' => $amount,
            'paid_amount' => 0,
            'remaining_amount' => $amount,
            'payment_status' => 'unpaid',
            'issued_at' => now()->subDays(10),
            'created_by_user_id' => $otherTech->user_id,
        ]);
    }

    public function test_approved_technician_can_operate_full_customers_module_via_web_and_api(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        [$techUser, $techProfile] = $this->createTechnician('TECH-000701', TechnicianApprovalStatus::Approved);
        [$otherTechUser, $otherTechProfile] = $this->createTechnician('TECH-000702', TechnicianApprovalStatus::Approved);

        // Web dashboard sidebar shows Customers link for approved technician
        $this->actingAs($techUser)
            ->get(route('technician.dashboard'))
            ->assertOk()
            ->assertSee(route('technician.customers.index'));

        // Create customer via Technician Web
        $this->actingAs($techUser)
            ->post(route('technician.customers.store'), [
                'name' => 'Tech Created Customer',
                'email' => 'techcust@example.lk',
                'phone' => '0775556677',
                'password' => 'Secret1234',
                'password_confirmation' => 'Secret1234',
                'customer_type' => 'business',
                'company_name' => 'TechCorp Ltd',
                'billing_address' => 'Kandy Road',
                'is_active' => true,
            ])
            ->assertRedirect();

        $customer = Customer::query()->whereHas('user', fn ($q) => $q->where('email', 'techcust@example.lk'))->firstOrFail();

        // List & view 360 profile via Technician Web
        $this->actingAs($techUser)
            ->get(route('technician.customers.index', ['search' => 'TechCorp']))
            ->assertOk()
            ->assertSee('Tech Created Customer')
            ->assertSee(route('technician.customers.outstanding', $customer));

        $this->actingAs($techUser)
            ->get(route('technician.customers.show', $customer))
            ->assertOk()
            ->assertSee('TechCorp Ltd');

        // Edit customer via Technician Web
        $this->actingAs($techUser)
            ->put(route('technician.customers.update', $customer), [
                'name' => 'Tech Updated Customer',
                'email' => 'techcust@example.lk',
                'phone' => '0775556677',
                'customer_type' => 'business',
                'company_name' => 'TechCorp Pvt Ltd',
                'billing_address' => 'Galle Road',
            ])
            ->assertRedirect(route('technician.customers.show', $customer));

        $this->assertSame('Tech Updated Customer', $customer->user->fresh()->name);

        // Deactivate & activate customer via Technician Web
        $this->actingAs($techUser)->patch(route('technician.customers.deactivate', $customer))->assertRedirect();
        $this->assertFalse($customer->user->fresh()->is_active);
        $this->actingAs($techUser)->patch(route('technician.customers.activate', $customer))->assertRedirect();
        $this->assertTrue($customer->user->fresh()->is_active);

        // Invoice created by OTHER technician is viewable, previewable, and payable by this approved technician
        $invoice = $this->createInvoiceForCustomer($admin, $customer, $otherTechProfile, 5000.00);

        $this->actingAs($techUser)
            ->get(route('technician.customers.outstanding', ['customer' => $customer, 'age_range' => '8_30']))
            ->assertOk()
            ->assertSee('INV-000777')
            ->assertSee('5,000.00');

        $this->actingAs($techUser)
            ->get(route('technician.customers.invoices.preview', [$customer, $invoice]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Overpayment rejected
        $this->actingAs($techUser)
            ->post(route('technician.customers.invoices.pay', [$customer, $invoice]), ['amount' => 6000])
            ->assertSessionHasErrors("payment_{$invoice->id}");

        // Partial payment via Web succeeds
        $this->actingAs($techUser)
            ->post(route('technician.customers.invoices.pay', [$customer, $invoice]), ['amount' => 2000])
            ->assertRedirect();
        $this->assertEquals(2000.00, (float) $invoice->fresh()->paid_amount);
        $this->assertEquals(3000.00, (float) $invoice->fresh()->remaining_amount);

        // API v1 full flow
        $this->app['auth']->forgetGuards();
        $techToken = $techUser->createToken('tech-cust-api')->plainTextToken;

        $this->withToken($techToken)
            ->getJson('/api/v1/technician/customers?search=TechCorp')
            ->assertOk()
            ->assertJsonPath('data.0.customer_code', $customer->customer_code)
            ->assertJsonPath('data.0.outstanding_amount', 3000);

        $this->withToken($techToken)
            ->getJson("/api/v1/technician/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.customer.company_name', 'TechCorp Pvt Ltd');

        $this->withToken($techToken)
            ->getJson("/api/v1/technician/customers/{$customer->id}/outstanding?age_range=8_30")
            ->assertOk()
            ->assertJsonPath('data.summary.total_remaining_amount', 3000)
            ->assertJsonPath('data.invoices.0.invoice_number', 'INV-000777');

        // API overpayment rejected
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/invoices/{$invoice->id}/payments", [
                'amount' => 4000,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'PAYMENT_EXCEEDS_REMAINING');

        // API remaining payment marks Paid
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/invoices/{$invoice->id}/payments", [
                'amount' => 3000,
            ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.remaining_amount', 0);

        // API invoice PDF download succeeds for approved technician
        $this->withToken($techToken)
            ->get("/api/v1/reports/{$invoice->service_report_id}/billing-document/pdf?type=invoice")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Approved technician CANNOT toggle Admin or another Technician account
        $this->assertFalse($techUser->can('toggleActivation', $admin));
        $this->assertFalse($techUser->can('toggleActivation', $otherTechUser));
    }

    public function test_pending_technician_and_customer_cannot_access_technician_customer_module(): void
    {
        [$pendingTechUser] = $this->createTechnician('TECH-000799', TechnicianApprovalStatus::Pending);
        $customerUser = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true]);
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000799']);

        // Pending technician blocked on web & API
        $this->actingAs($pendingTechUser)
            ->get(route('technician.customers.index'))
            ->assertRedirect();

        $this->app['auth']->forgetGuards();
        $pendingToken = $pendingTechUser->createToken('pending')->plainTextToken;
        $this->withToken($pendingToken)
            ->getJson('/api/v1/technician/customers')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'TECHNICIAN_NOT_APPROVED');

        // Customer blocked on web & API
        $this->app['auth']->forgetGuards();
        $this->actingAs($customerUser)
            ->get(route('technician.customers.index'))
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $custToken = $customerUser->createToken('cust')->plainTextToken;
        $this->withToken($custToken)
            ->getJson("/api/v1/technician/customers/{$customer->id}/outstanding")
            ->assertForbidden();
    }
}
