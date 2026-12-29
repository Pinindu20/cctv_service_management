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
use App\Models\DirectBillingDocument;
use App\Models\DirectBillingExpense;
use App\Models\DirectBillingMaterial;
use App\Models\District;
use App\Models\ServiceReport;
use App\Models\ServiceReportExpense;
use App\Models\ServiceReportMaterial;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\CustomerInvoiceService;
use Database\Seeders\CompanyDetailSeeder;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerBillingPortalTest extends TestCase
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
            CompanyDetailSeeder::class,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function createBillingFixture(): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true, 'name' => 'Ops Admin']);

        $customerUser = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true, 'name' => 'Kamal Perera']);
        $customer = Customer::query()->create([
            'user_id' => $customerUser->id,
            'customer_code' => 'CUS-000501',
            'existing_outstanding_amount' => 10000.00,
            'existing_outstanding_paid' => 0.00,
            'existing_outstanding_remaining' => 10000.00,
        ]);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000501',
            'site_name' => 'Colombo HQ',
            'address_line_1' => '100 Galle Rd',
            'contact_number' => '0771112233',
        ]);

        $otherCustomerUser = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true, 'name' => 'Other Customer']);
        $otherCustomer = Customer::query()->create([
            'user_id' => $otherCustomerUser->id,
            'customer_code' => 'CUS-000502',
        ]);

        $techUser = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true, 'name' => 'Sahan Silva']);
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000501',
            'nic' => '199112345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'is_available_for_dispatch' => true,
        ]);

        $complaint = Complaint::query()->create([
            'complaint_number' => 'CMP-000501',
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'reported_by_user_id' => $customerUser->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'NVR HDD Replacement',
            'description' => 'Storage failure on main recorder.',
            'current_status' => ComplaintStatus::Completed,
            'is_open_for_acceptance' => false,
        ]);

        $visit = ServiceVisit::query()->create([
            'visit_number' => 'VST-000501',
            'complaint_id' => $complaint->id,
            'technician_id' => $technician->id,
            'worksite_id' => $worksite->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now($tz)->subDays(5),
            'scheduled_end_at' => now($tz)->subDays(5)->addHours(2),
            'status' => ServiceVisitStatus::Completed,
        ]);

        // Service Report with BOTH quotation and invoice (total: 25,000)
        $report = ServiceReport::query()->create([
            'report_number' => 'RPT-000501',
            'service_visit_id' => $visit->id,
            'technician_id' => $technician->id,
            'technician_name_snapshot' => $techUser->name,
            'problem_description' => 'HDD failed',
            'diagnosis' => 'Bad sectors',
            'work_performed' => 'Replaced HDD',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now($tz)->subDays(5),
            'quotation_number' => 'QUO-000501',
            'quotation_generated_at' => now($tz)->subDays(5),
            'invoice_number' => 'INV-000501',
            'invoice_generated_at' => now($tz)->subDays(4),
            'billing_document_type' => 'invoice',
            'billing_document_number' => 'INV-000501',
            'billing_document_generated_at' => now($tz)->subDays(4),
        ]);

        ServiceReportMaterial::query()->create([
            'service_visit_id' => $visit->id,
            'service_report_id' => $report->id,
            'material_name' => '4TB Surveillance HDD',
            'quantity' => 1,
            'unit' => 'pcs',
            'unit_cost' => 20000.00,
        ]);
        ServiceReportExpense::query()->create([
            'service_visit_id' => $visit->id,
            'service_report_id' => $report->id,
            'expense_name' => 'Installation Labor',
            'price' => 5000.00,
        ]);

        // Direct Billing Document with Invoice (total: 15,000)
        $directInvoiceDoc = DirectBillingDocument::query()->create([
            'technician_id' => $technician->id,
            'created_by_user_id' => $techUser->id,
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'customer_mode' => 'existing',
            'customer_name' => $customerUser->name,
            'title' => 'Extra Bullet Camera Supply',
            'document_type' => 'invoice',
            'invoice_number' => 'INV-000502',
            'invoice_generated_at' => now($tz)->subDays(2),
            'materials_subtotal' => 12000.00,
            'expenses_subtotal' => 3000.00,
            'grand_total' => 15000.00,
            'issued_at' => now($tz)->subDays(2),
        ]);
        DirectBillingMaterial::query()->create([
            'direct_billing_document_id' => $directInvoiceDoc->id,
            'material_name' => 'IP Bullet Camera',
            'quantity' => 1,
            'unit' => 'pcs',
            'unit_cost' => 12000.00,
        ]);
        DirectBillingExpense::query()->create([
            'direct_billing_document_id' => $directInvoiceDoc->id,
            'expense_name' => 'Mounting & Cabling',
            'price' => 3000.00,
        ]);

        // Direct Billing Document with Quotation ONLY (total: 8,500)
        $directQuotationDoc = DirectBillingDocument::query()->create([
            'technician_id' => $technician->id,
            'created_by_user_id' => $techUser->id,
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'customer_mode' => 'existing',
            'customer_name' => $customerUser->name,
            'title' => 'Wi-Fi Access Point Upgrade',
            'document_type' => 'quotation',
            'quotation_number' => 'QUO-000502',
            'quotation_generated_at' => now($tz)->subDay(),
            'materials_subtotal' => 7500.00,
            'expenses_subtotal' => 1000.00,
            'grand_total' => 8500.00,
            'issued_at' => now($tz)->subDay(),
        ]);
        DirectBillingMaterial::query()->create([
            'direct_billing_document_id' => $directQuotationDoc->id,
            'material_name' => 'Dual-Band AP',
            'quantity' => 1,
            'unit' => 'pcs',
            'unit_cost' => 7500.00,
        ]);
        DirectBillingExpense::query()->create([
            'direct_billing_document_id' => $directQuotationDoc->id,
            'expense_name' => 'Configuration',
            'price' => 1000.00,
        ]);

        $invoiceService = app(CustomerInvoiceService::class);
        $srInvoice = $invoiceService->syncFromServiceReport($report, $admin);
        $directInvoice = $invoiceService->syncFromDirectBillingDocument($directInvoiceDoc, $techUser);

        // Payments: 6,000 against existing outstanding + 10,000 partial on INV-000501
        $invoiceService->recordExistingOutstandingPayment($customer, 6000.00, $admin, 'Opening balance bank transfer');
        $invoiceService->recordPayment($srInvoice, 10000.00, $admin, 'First installment via transfer');

        // Total invoice amount (incl. 10k existing outstanding): 25,000 + 15,000 + 10,000 = 50,000
        // Total paid amount: 6,000 + 10,000 = 16,000
        // Total remaining amount: 50,000 - 16,000 = 34,000
        // Most recent payment: 10,000 (INV-000501)

        return [
            'admin' => $admin,
            'customerUser' => $customerUser,
            'customer' => $customer->fresh(),
            'otherCustomerUser' => $otherCustomerUser,
            'otherCustomer' => $otherCustomer,
            'techUser' => $techUser,
            'report' => $report,
            'directInvoiceDoc' => $directInvoiceDoc,
            'directQuotationDoc' => $directQuotationDoc,
            'srInvoice' => $srInvoice->fresh(),
            'directInvoice' => $directInvoice->fresh(),
        ];
    }

    public function test_customer_web_billing_page_shows_sidebar_link_header_totals_and_separated_sections(): void
    {
        $fixture = $this->createBillingFixture();

        $response = $this->actingAs($fixture['customerUser'])
            ->get(route('customer.billing.index'));

        $response->assertOk()
            ->assertSee('Billing')
            ->assertSee(route('customer.billing.index'), false)
            ->assertSee('Total Invoice Amount')
            ->assertSee('Total Paid Amount')
            ->assertSee('Total Remaining Amount')
            ->assertSee('Most Recent Payment')
            ->assertSee('LKR 50,000.00')
            ->assertSee('LKR 16,000.00')
            ->assertSee('LKR 34,000.00')
            ->assertSee('LKR 10,000.00')
            // Separated sections
            ->assertSee('Invoices')
            ->assertSee('Quotations')
            ->assertSee('Existing Payments')
            // Invoice entries
            ->assertSee('INV-000501')
            ->assertSee('INV-000502')
            // Quotation entries (both service report and direct billing)
            ->assertSee('QUO-000501')
            ->assertSee('QUO-000502')
            ->assertSee('Wi-Fi Access Point Upgrade')
            // Payment entries & opening balance
            ->assertSee('Opening balance bank transfer')
            ->assertSee('First installment via transfer')
            ->assertSee('Existing Outstanding');
    }

    public function test_customer_web_billing_filters_work_for_each_section(): void
    {
        $fixture = $this->createBillingFixture();

        $this->actingAs($fixture['customerUser'])
            ->get(route('customer.billing.index', [
                'tab' => 'invoices',
                'invoice_status' => 'partial',
            ]))
            ->assertOk()
            ->assertSee('INV-000501')
            ->assertDontSee('INV-000502');

        $this->actingAs($fixture['customerUser'])
            ->get(route('customer.billing.index', [
                'tab' => 'quotations',
                'quotation_status' => 'quoted',
            ]))
            ->assertOk()
            ->assertSee('QUO-000502')
            ->assertDontSee('QUO-000501');

        $this->actingAs($fixture['customerUser'])
            ->get(route('customer.billing.index', [
                'tab' => 'payments',
                'payment_type' => 'existing_outstanding',
            ]))
            ->assertOk()
            ->assertSee('Opening balance bank transfer')
            ->assertDontSee('First installment via transfer');
    }

    public function test_customer_billing_api_returns_header_summary_and_separated_lists(): void
    {
        $fixture = $this->createBillingFixture();

        Sanctum::actingAs($fixture['customerUser']);

        $response = $this->getJson('/api/v1/customer/billing');

        $response->assertOk()
            ->assertJsonPath('data.currency', 'LKR')
            ->assertJsonPath('data.summary.invoice_count', 2)
            ->assertJsonPath('data.summary.quotation_count', 2)
            ->assertJsonPath('data.summary.payment_count', 2)
            ->assertJsonPath('data.summary.total_invoice_amount', 50000)
            ->assertJsonPath('data.summary.total_paid_amount', 16000)
            ->assertJsonPath('data.summary.total_remaining_amount', 34000)
            ->assertJsonPath('data.summary.invoices_only_amount', 40000)
            ->assertJsonPath('data.most_recent_payment.amount', 10000)
            ->assertJsonPath('data.most_recent_payment.invoice_numbers.0', 'INV-000501')
            ->assertJsonPath('data.existing_outstanding.amount', 10000)
            ->assertJsonPath('data.existing_outstanding.paid_amount', 6000)
            ->assertJsonPath('data.existing_outstanding.remaining_amount', 4000)
            ->assertJsonCount(2, 'data.invoices')
            ->assertJsonCount(2, 'data.quotations')
            ->assertJsonCount(2, 'data.existing_payments');

        // Filtered paginated endpoints
        $this->getJson('/api/v1/customer/billing/invoices?payment_status=unpaid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_number', 'INV-000502');

        $this->getJson('/api/v1/customer/billing/quotations?status=invoiced')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.quotation_number', 'QUO-000501')
            ->assertJsonPath('data.0.invoice_number', 'INV-000501');

        $this->getJson('/api/v1/customer/billing/payments?payment_type=existing_outstanding')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_existing_outstanding', true)
            ->assertJsonPath('data.0.amount', 6000);
    }

    public function test_customer_can_preview_and_download_own_pdfs_and_cannot_access_others(): void
    {
        $fixture = $this->createBillingFixture();
        $customerUser = $fixture['customerUser'];
        $otherCustomerUser = $fixture['otherCustomerUser'];

        // Web preview & download for owning customer
        $this->actingAs($customerUser)
            ->get(route('customer.billing.invoices.preview', $fixture['srInvoice']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($customerUser)
            ->get(route('customer.billing.invoices.download', $fixture['directInvoice']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($customerUser)
            ->get(route('customer.billing.quotations.service-report.download', $fixture['report']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($customerUser)
            ->get(route('customer.billing.quotations.direct.preview', $fixture['directQuotationDoc']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Cross-customer Web access blocked
        $this->actingAs($otherCustomerUser)
            ->get(route('customer.billing.invoices.download', $fixture['srInvoice']))
            ->assertForbidden();

        $this->actingAs($otherCustomerUser)
            ->get(route('customer.billing.quotations.service-report.download', $fixture['report']))
            ->assertForbidden();

        $this->actingAs($otherCustomerUser)
            ->get(route('customer.billing.quotations.direct.download', $fixture['directQuotationDoc']))
            ->assertForbidden();

        // API PDF downloads for owning customer
        Sanctum::actingAs($customerUser);

        $this->get(route('api.v1.customer.billing.invoices.pdf', $fixture['srInvoice']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('api.v1.customer.billing.invoices.pdf', $fixture['directInvoice']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('api.v1.customer.billing.quotations.service-report.pdf', $fixture['report']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('api.v1.customer.billing.quotations.direct.pdf', $fixture['directQuotationDoc']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Cross-customer API access blocked
        Sanctum::actingAs($otherCustomerUser);

        $this->getJson(route('api.v1.customer.billing.invoices.pdf', $fixture['directInvoice']))
            ->assertForbidden();

        $this->getJson(route('api.v1.customer.billing.quotations.service-report.pdf', $fixture['report']))
            ->assertForbidden();

        $this->getJson(route('api.v1.customer.billing.quotations.direct.pdf', $fixture['directQuotationDoc']))
            ->assertForbidden();
    }

    public function test_non_customer_roles_cannot_access_customer_billing_endpoints(): void
    {
        $fixture = $this->createBillingFixture();

        foreach ([$fixture['admin'], $fixture['techUser']] as $user) {
            $this->actingAs($user)
                ->get(route('customer.billing.index'))
                ->assertForbidden();

            Sanctum::actingAs($user);

            $this->getJson('/api/v1/customer/billing')
                ->assertForbidden();
        }
    }
}
