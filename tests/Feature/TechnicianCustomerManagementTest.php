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

    public function test_approved_technician_can_auto_settle_outstanding_fifo_via_web_and_api(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        [$techUser] = $this->createTechnician('TECH-000810', TechnicianApprovalStatus::Approved);
        [$pendingTechUser] = $this->createTechnician('TECH-000811', TechnicianApprovalStatus::Pending);
        $customerUser = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true]);
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000810']);

        $inv1 = CustomerInvoice::query()->create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-000811',
            'invoice_amount' => 2000.00,
            'paid_amount' => 0.00,
            'remaining_amount' => 2000.00,
            'payment_status' => 'unpaid',
            'issued_at' => now()->subDays(25),
            'created_by_user_id' => $admin->id,
        ]);
        $inv2 = CustomerInvoice::query()->create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-000812',
            'invoice_amount' => 3000.00,
            'paid_amount' => 0.00,
            'remaining_amount' => 3000.00,
            'payment_status' => 'unpaid',
            'issued_at' => now()->subDays(10),
            'created_by_user_id' => $admin->id,
        ]);
        $inv3 = CustomerInvoice::query()->create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-000813',
            'invoice_amount' => 4000.00,
            'paid_amount' => 0.00,
            'remaining_amount' => 4000.00,
            'payment_status' => 'unpaid',
            'issued_at' => now()->subDays(2),
            'created_by_user_id' => $admin->id,
        ]);

        // Technician Web auto-settle 2,500 -> inv1 paid, inv2 partial (500 paid, 2,500 remaining)
        $this->actingAs($techUser)
            ->post(route('technician.customers.outstanding.settle', $customer), ['amount' => 2500.00])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('paid', $inv1->fresh()->payment_status);
        $this->assertSame('partial', $inv2->fresh()->payment_status);
        $this->assertEquals(2500.00, (float) $inv2->fresh()->remaining_amount);
        $this->assertSame('unpaid', $inv3->fresh()->payment_status);

        // Technician API outstanding includes overall_remaining_amount and last_payment
        $this->app['auth']->forgetGuards();
        $techToken = $techUser->createToken('tech-settle-api')->plainTextToken;

        $this->withToken($techToken)
            ->getJson("/api/v1/technician/customers/{$customer->id}/outstanding")
            ->assertOk()
            ->assertJsonPath('data.overall_remaining_amount', 6500)
            ->assertJsonPath('data.last_payment.amount', 2500)
            ->assertJsonPath('data.last_payment.is_batch', true);

        // API overpayment rejected with 422 PAYMENT_EXCEEDS_OUTSTANDING
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/outstanding/settle", ['amount' => 7000])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'PAYMENT_EXCEEDS_OUTSTANDING');

        // API auto-settle 3,000 -> inv2 paid, inv3 partial (500 paid, 3,500 remaining)
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/outstanding/settle", ['amount' => 3000])
            ->assertOk()
            ->assertJsonPath('data.total_allocated', 3000)
            ->assertJsonPath('data.settled_count', 2)
            ->assertJsonPath('data.remaining_outstanding', 3500)
            ->assertJsonPath('data.last_payment.amount', 3000);

        $this->assertSame('paid', $inv2->fresh()->payment_status);
        $this->assertSame('partial', $inv3->fresh()->payment_status);
        $this->assertEquals(3500.00, (float) $inv3->fresh()->remaining_amount);

        // Pending tech & customer blocked from settle endpoints
        $this->app['auth']->forgetGuards();
        $this->actingAs($pendingTechUser)
            ->post(route('technician.customers.outstanding.settle', $customer), ['amount' => 100])
            ->assertRedirect();

        $this->app['auth']->forgetGuards();
        $pendingToken = $pendingTechUser->createToken('pending-settle')->plainTextToken;
        $this->withToken($pendingToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/outstanding/settle", ['amount' => 100])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'TECHNICIAN_NOT_APPROVED');

        $this->app['auth']->forgetGuards();
        $custToken = $customerUser->createToken('cust-settle')->plainTextToken;
        $this->withToken($custToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/outstanding/settle", ['amount' => 100])
            ->assertForbidden();
    }

    public function test_approved_technician_can_manage_and_settle_existing_outstanding_via_web_and_api(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        [$techUser] = $this->createTechnician('TECH-000820', TechnicianApprovalStatus::Approved);

        // Create via Technician Web with existing outstanding = 1,800.00
        $this->actingAs($techUser)
            ->post(route('technician.customers.store'), [
                'name' => 'Tech Opening Cust',
                'email' => 'techopen@example.lk',
                'phone' => '0778889900',
                'password' => 'Secret1234',
                'password_confirmation' => 'Secret1234',
                'customer_type' => 'individual',
                'existing_outstanding_amount' => 1800.00,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $customer = Customer::query()->whereHas('user', fn ($q) => $q->where('email', 'techopen@example.lk'))->firstOrFail();
        $this->assertEquals(1800.00, (float) $customer->existing_outstanding_remaining);

        // Edit via Technician Web to 2,000.00
        $this->actingAs($techUser)
            ->put(route('technician.customers.update', $customer), [
                'name' => 'Tech Opening Cust',
                'email' => 'techopen@example.lk',
                'phone' => '0778889900',
                'customer_type' => 'individual',
                'existing_outstanding_amount' => 2000.00,
            ])
            ->assertRedirect(route('technician.customers.show', $customer));

        $inv = CustomerInvoice::query()->create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-000821',
            'invoice_amount' => 1500.00,
            'paid_amount' => 0.00,
            'remaining_amount' => 1500.00,
            'payment_status' => 'unpaid',
            'issued_at' => now()->subDays(5),
            'created_by_user_id' => $admin->id,
        ]);

        // Pay existing outstanding via Technician Web (500.00)
        $this->actingAs($techUser)
            ->post(route('technician.customers.existing-outstanding.pay', $customer), ['amount' => 500.00])
            ->assertRedirect()
            ->assertSessionHas('success');

        $customer->refresh();
        $this->assertEquals(500.00, (float) $customer->existing_outstanding_paid);
        $this->assertEquals(1500.00, (float) $customer->existing_outstanding_remaining);

        // Technician API outstanding & FIFO auto-settle (2,000.00 -> pays 1,500 existing first, then 500 on invoice)
        $this->app['auth']->forgetGuards();
        $techToken = $techUser->createToken('tech-existing-api')->plainTextToken;

        $this->withToken($techToken)
            ->getJson("/api/v1/technician/customers/{$customer->id}/outstanding")
            ->assertOk()
            ->assertJsonPath('data.existing_outstanding.amount', 2000)
            ->assertJsonPath('data.existing_outstanding.paid_amount', 500)
            ->assertJsonPath('data.existing_outstanding.remaining_amount', 1500)
            ->assertJsonPath('data.overall_remaining_amount', 3000)
            ->assertJsonPath('data.summary.total_invoice_amount', 3500)
            ->assertJsonPath('data.summary.total_paid_amount', 500)
            ->assertJsonPath('data.summary.total_remaining_amount', 3000);

        $this->withToken($techToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/outstanding/settle", ['amount' => 2000])
            ->assertOk()
            ->assertJsonPath('data.allocations.0.is_existing_outstanding', true)
            ->assertJsonPath('data.allocations.0.applied_amount', 1500)
            ->assertJsonPath('data.allocations.1.invoice_number', 'INV-000821')
            ->assertJsonPath('data.allocations.1.applied_amount', 500)
            ->assertJsonPath('data.remaining_outstanding', 1000);

        $this->assertEquals(0.00, (float) $customer->fresh()->existing_outstanding_remaining);
        $this->assertEquals(1000.00, (float) $inv->fresh()->remaining_amount);

        // API individual existing payment rejected once paid in full
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/customers/{$customer->id}/outstanding/existing/payments", ['amount' => 100])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'EXISTING_OUTSTANDING_ALREADY_PAID');
    }
}
