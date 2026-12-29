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
use App\Models\DirectBillingDocument;
use App\Models\District;
use App\Models\Material;
use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\CompanyDetailService;
use App\Services\CustomerInvoiceService;
use App\Services\ServiceReportPdfService;
use Database\Seeders\CompanyDetailSeeder;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\ExpenseSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerOutstandingTest extends TestCase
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

    /**
     * @return array{admin: User, customerUser: User, customer: Customer, techUser: User, complaint: Complaint, worksite: CustomerWorksite, technician: Technician}
     */
    private function createBaseFixture(): array
    {
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $customerUser = User::factory()->withRole(UserRole::Customer)->create([
            'is_active' => true,
            'name' => 'Perera Holdings',
        ]);
        $customer = Customer::query()->create([
            'user_id' => $customerUser->id,
            'customer_code' => 'CUS-000500',
        ]);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000500',
            'site_name' => 'Colombo HQ',
            'address_line_1' => '100 Galle Rd',
            'contact_number' => '0771112223',
        ]);
        $techUser = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true]);
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000500',
            'nic' => '199212345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'is_available_for_dispatch' => true,
        ]);
        $complaint = Complaint::query()->create([
            'complaint_number' => 'CMP-000500',
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'reported_by_user_id' => $customerUser->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'NVR power issue',
            'description' => 'NVR shutting down intermittently.',
            'current_status' => ComplaintStatus::InProgress,
            'is_open_for_acceptance' => false,
        ]);

        return compact('admin', 'customerUser', 'customer', 'techUser', 'complaint', 'worksite', 'technician');
    }

    private function createVisit(array $fixture, string $visitNumber): ServiceVisit
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return ServiceVisit::query()->create([
            'visit_number' => $visitNumber,
            'complaint_id' => $fixture['complaint']->id,
            'technician_id' => $fixture['technician']->id,
            'worksite_id' => $fixture['worksite']->id,
            'scheduled_by_user_id' => $fixture['admin']->id,
            'scheduled_start_at' => now($tz)->subHour(),
            'scheduled_end_at' => now($tz)->addHour(),
            'arrived_at' => now($tz)->subMinutes(45),
            'started_at' => now($tz)->subMinutes(30),
            'status' => ServiceVisitStatus::InProgress,
        ]);
    }

    public function test_invoice_persists_on_submit_post_quotation_and_api_and_syncs_on_edit(): void
    {
        $fixture = $this->createBaseFixture();
        $material = Material::query()->create([
            'name' => '12V Power Adapter',
            'part_code' => 'PWR-12V',
            'default_unit' => 'pcs',
            'default_unit_cost' => 1500.00,
            'is_active' => true,
        ]);

        // 1) Web complete directly with Invoice
        $visit1 = $this->createVisit($fixture, 'VST-000501');
        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.materials.store', $visit1), [
                'material_id' => $material->id,
                'quantity' => 2,
                'unit' => 'pcs',
                'unit_cost' => 1500.00,
            ])->assertRedirect();

        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.expenses.store', $visit1), [
                'expense_name' => 'Transport Fee',
                'price' => 500.00,
            ])->assertRedirect();

        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.complete', $visit1), [
                'problem_description' => 'Adapter failed.',
                'work_performed' => 'Replaced adapters.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ])->assertRedirect();

        $inv1 = CustomerInvoice::query()->where('invoice_number', 'INV-000001')->firstOrFail();
        $this->assertSame($fixture['customer']->id, $inv1->customer_id);
        $this->assertEquals(3500.00, (float) $inv1->invoice_amount);
        $this->assertEquals(0.00, (float) $inv1->paid_amount);
        $this->assertEquals(3500.00, (float) $inv1->remaining_amount);
        $this->assertSame('unpaid', $inv1->payment_status);
        $this->assertNotNull($inv1->issued_at);

        // Editing items updates CustomerInvoice amount & remaining
        $this->actingAs($fixture['techUser'])
            ->put(route('technician.visits.billing-items.update', $visit1), [
                'materials' => [
                    [
                        'material_id' => $material->id,
                        'material_name' => $material->name,
                        'quantity' => 3,
                        'unit' => 'pcs',
                        'unit_cost' => 1500.00,
                    ],
                ],
                'expenses' => [
                    [
                        'expense_name' => 'Transport Fee',
                        'price' => 1000.00,
                    ],
                ],
            ])->assertRedirect();

        $inv1->refresh();
        $this->assertEquals(5500.00, (float) $inv1->invoice_amount);
        $this->assertEquals(5500.00, (float) $inv1->remaining_amount);

        // 2) Quotation first -> Create Invoice after
        $visit2 = $this->createVisit($fixture, 'VST-000502');
        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.expenses.store', $visit2), [
                'expense_name' => 'Inspection Fee',
                'price' => 2000.00,
            ])->assertRedirect();

        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.complete', $visit2), [
                'problem_description' => 'Check cabling.',
                'work_performed' => 'Inspected lines.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'quotation',
            ])->assertRedirect();

        $this->assertDatabaseCount('customer_invoices', 1);

        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.billing-document.generate', $visit2), ['type' => 'invoice'])
            ->assertRedirect();

        $inv2 = CustomerInvoice::query()->where('invoice_number', 'INV-000002')->firstOrFail();
        $this->assertEquals(2000.00, (float) $inv2->invoice_amount);

        // 3) API complete with Invoice
        $visit3 = $this->createVisit($fixture, 'VST-000503');
        $this->app['auth']->forgetGuards();
        $techToken = $fixture['techUser']->createToken('tech')->plainTextToken;
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/visits/{$visit3->id}/expenses", [
                'expense_name' => 'Callout Charge',
                'price' => 1200.00,
            ])->assertCreated();

        $this->withToken($techToken)
            ->postJson("/api/v1/technician/visits/{$visit3->id}/complete", [
                'work_performed' => 'Completed callout check.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ])->assertCreated();

        $inv3 = CustomerInvoice::query()->where('invoice_number', 'INV-000003')->firstOrFail();
        $this->assertEquals(1200.00, (float) $inv3->invoice_amount);
    }

    public function test_outstanding_page_payments_validation_filters_and_authorization(): void
    {
        $fixture = $this->createBaseFixture();
        $tz = config('app.timezone', 'Asia/Colombo');

        // Create 2 invoices via API/web then adjust issued_at for age/date filtering
        $visit1 = $this->createVisit($fixture, 'VST-000601');
        $visit2 = $this->createVisit($fixture, 'VST-000602');

        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.expenses.store', $visit1), ['expense_name' => 'Service A', 'price' => 5000]);
        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.complete', $visit1), [
                'problem_description' => 'Issue A',
                'work_performed' => 'Fixed Issue A',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ]);

        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.expenses.store', $visit2), ['expense_name' => 'Service B', 'price' => 3000]);
        $this->actingAs($fixture['techUser'])
            ->post(route('technician.visits.complete', $visit2), [
                'problem_description' => 'Issue B',
                'work_performed' => 'Fixed Issue B',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ]);

        $inv1 = CustomerInvoice::query()->where('invoice_number', 'INV-000001')->firstOrFail();
        $inv2 = CustomerInvoice::query()->where('invoice_number', 'INV-000002')->firstOrFail();

        $inv1->update(['issued_at' => now($tz)->subDays(2)]);
        $inv2->update(['issued_at' => now($tz)->subDays(45)]);

        // Admin customers index links customer name to outstanding page
        $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee(route('admin.customers.outstanding', $fixture['customer']))
            ->assertSee('8,000.00');

        // View outstanding page
        $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.outstanding', $fixture['customer']))
            ->assertOk()
            ->assertSee('INV-000001')
            ->assertSee('INV-000002')
            ->assertSee('8,000.00')
            ->assertSee('2 days')
            ->assertSee('45 days')
            ->assertSee(route('admin.reports.billing-document.preview', ['report' => $inv1->service_report_id, 'type' => 'invoice']));

        // Reject overpayment > invoice_amount
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.invoices.pay', [$fixture['customer'], $inv1]), ['amount' => 6000.00])
            ->assertSessionHasErrors("payment_{$inv1->id}");
        $this->assertEquals(0.00, (float) $inv1->fresh()->paid_amount);

        // Partial payment succeeds
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.invoices.pay', [$fixture['customer'], $inv1]), ['amount' => 2000.00])
            ->assertRedirect();

        $inv1->refresh();
        $this->assertEquals(2000.00, (float) $inv1->paid_amount);
        $this->assertEquals(3000.00, (float) $inv1->remaining_amount);
        $this->assertSame('partial', $inv1->payment_status);
        $this->assertDatabaseHas('customer_invoice_payments', [
            'customer_invoice_id' => $inv1->id,
            'amount' => 2000.00,
        ]);

        // Reject payment > remaining_amount (even if <= invoice_amount)
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.invoices.pay', [$fixture['customer'], $inv1]), ['amount' => 3500.00])
            ->assertSessionHasErrors("payment_{$inv1->id}");
        $this->assertEquals(2000.00, (float) $inv1->fresh()->paid_amount);

        // Pay remaining balance -> Paid in Full
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.invoices.pay', [$fixture['customer'], $inv1]), ['amount' => 3000.00])
            ->assertRedirect();

        $inv1->refresh();
        $this->assertEquals(5000.00, (float) $inv1->paid_amount);
        $this->assertEquals(0.00, (float) $inv1->remaining_amount);
        $this->assertSame('paid', $inv1->payment_status);

        // Age filter: 0_7 shows only INV-000001
        $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.outstanding', ['customer' => $fixture['customer'], 'age_range' => '0_7']))
            ->assertOk()
            ->assertSee('INV-000001')
            ->assertDontSee('INV-000002')
            ->assertSee('5,000.00');

        // Age filter: 31_60 shows only INV-000002
        $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.outstanding', ['customer' => $fixture['customer'], 'age_range' => '31_60']))
            ->assertOk()
            ->assertSee('INV-000002')
            ->assertDontSee('INV-000001')
            ->assertSee('3,000.00');

        // Date range filter
        $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.outstanding', [
                'customer' => $fixture['customer'],
                'date_from' => now($tz)->subDays(10)->toDateString(),
                'date_to' => now($tz)->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('INV-000001')
            ->assertDontSee('INV-000002');

        // Non-admin (Customer & Technician) forbidden
        $this->actingAs($fixture['customerUser'])
            ->get(route('admin.customers.outstanding', $fixture['customer']))
            ->assertForbidden();
        $this->actingAs($fixture['customerUser'])
            ->post(route('admin.customers.invoices.pay', [$fixture['customer'], $inv2]), ['amount' => 100])
            ->assertForbidden();

        $this->actingAs($fixture['techUser'])
            ->get(route('admin.customers.outstanding', $fixture['customer']))
            ->assertForbidden();
        $this->actingAs($fixture['techUser'])
            ->post(route('admin.customers.invoices.pay', [$fixture['customer'], $inv2]), ['amount' => 100])
            ->assertForbidden();
    }

    public function test_fifo_auto_settle_allocates_oldest_to_newest_and_validates_limit(): void
    {
        $fixture = $this->createBaseFixture();
        $tz = config('app.timezone', 'Asia/Colombo');

        $invOld = $this->createDirectCustomerInvoice($fixture, 'INV-000801', 2000.00, now($tz)->subDays(30));
        $invMid = $this->createDirectCustomerInvoice($fixture, 'INV-000802', 3000.00, now($tz)->subDays(15));
        $invNew = $this->createDirectCustomerInvoice($fixture, 'INV-000803', 4000.00, now($tz)->subDays(2));

        // Reject settlement exceeding total remaining (9,000.00)
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.outstanding.settle', $fixture['customer']), [
                'amount' => 9500.00,
            ])
            ->assertSessionHasErrors('settle_amount');

        $this->assertEquals(2000.00, (float) $invOld->fresh()->remaining_amount);
        $this->assertEquals(3000.00, (float) $invMid->fresh()->remaining_amount);
        $this->assertEquals(4000.00, (float) $invNew->fresh()->remaining_amount);

        // One-time settlement of 3,500.00 -> oldest paid (2,000), middle partial (1,500), newest untouched (4,000)
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.outstanding.settle', $fixture['customer']), [
                'amount' => 3500.00,
                'notes' => 'Bank transfer #BT-100',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $invOld->refresh();
        $invMid->refresh();
        $invNew->refresh();

        $this->assertSame('paid', $invOld->payment_status);
        $this->assertEquals(2000.00, (float) $invOld->paid_amount);
        $this->assertEquals(0.00, (float) $invOld->remaining_amount);

        $this->assertSame('partial', $invMid->payment_status);
        $this->assertEquals(1500.00, (float) $invMid->paid_amount);
        $this->assertEquals(1500.00, (float) $invMid->remaining_amount);

        $this->assertSame('unpaid', $invNew->payment_status);
        $this->assertEquals(0.00, (float) $invNew->paid_amount);
        $this->assertEquals(4000.00, (float) $invNew->remaining_amount);

        $lastPayment = app(CustomerInvoiceService::class)->getLatestPaymentSummary($fixture['customer']);
        $this->assertNotNull($lastPayment);
        $this->assertEquals(3500.00, $lastPayment['amount']);
        $this->assertTrue($lastPayment['is_batch']);
        $this->assertSame(['INV-000801', 'INV-000802'], $lastPayment['invoice_numbers']);

        // Outstanding page displays most recent payment and remaining balance
        $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.outstanding', $fixture['customer']))
            ->assertOk()
            ->assertSee('Most Recent Payment')
            ->assertSee('3,500.00')
            ->assertSee('5,500.00')
            ->assertSee('Auto-Settle Outstanding (Existing First, Then Oldest Invoices)');

        // Settle remaining 5,500.00 -> all 3 paid
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.outstanding.settle', $fixture['customer']), [
                'amount' => 5500.00,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('paid', $invMid->fresh()->payment_status);
        $this->assertSame('paid', $invNew->fresh()->payment_status);
        $this->assertEquals(0.00, app(CustomerInvoiceService::class)->getOverallRemainingAmount($fixture['customer']));

        // Customer & Technician forbidden on admin settle route
        $this->actingAs($fixture['customerUser'])
            ->post(route('admin.customers.outstanding.settle', $fixture['customer']), ['amount' => 100])
            ->assertForbidden();
        $this->actingAs($fixture['techUser'])
            ->post(route('admin.customers.outstanding.settle', $fixture['customer']), ['amount' => 100])
            ->assertForbidden();
    }

    public function test_invoice_pdf_views_show_invoice_total_and_payment_history_while_quotation_keeps_grand_total(): void
    {
        $fixture = $this->createBaseFixture();
        $tz = config('app.timezone', 'Asia/Colombo');

        $invOld = $this->createDirectCustomerInvoice($fixture, 'INV-000901', 2500.00, now($tz)->subDays(20));
        $invMid = $this->createDirectCustomerInvoice($fixture, 'INV-000902', 4000.00, now($tz)->subDays(10));

        // Partial payment on invOld (1,000) so remaining = 1,500
        app(CustomerInvoiceService::class)->recordPayment($invOld, 1000.00, $fixture['admin'], 'Cash');

        // Batch settlement of 500 -> applied to oldest (invOld) leaving 1,000 on invOld and 4,000 on invMid
        $invOld2 = $this->createDirectCustomerInvoice($fixture, 'INV-000903', 3000.00, now($tz)->subDays(1));

        // Service Report with both quotation and invoice
        $visit = $this->createVisit($fixture, 'VST-000900');
        $report = ServiceReport::query()->create([
            'report_number' => 'RPT-000900',
            'service_visit_id' => $visit->id,
            'technician_id' => $fixture['technician']->id,
            'technician_name_snapshot' => $fixture['techUser']->name,
            'problem_description' => 'Cable fault.',
            'work_performed' => 'Replaced cable.',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now($tz),
            'billing_document_type' => 'invoice',
            'billing_document_number' => 'INV-000904',
            'billing_document_generated_at' => now($tz),
            'quotation_number' => 'QTN-000904',
            'quotation_generated_at' => now($tz),
            'invoice_number' => 'INV-000904',
            'invoice_generated_at' => now($tz),
        ]);
        $report->expenses()->create([
            'service_visit_id' => $visit->id,
            'expense_name' => 'Service Fee',
            'price' => 3500.00,
        ]);
        $currentInvoice = app(CustomerInvoiceService::class)->syncFromServiceReport($report, $fixture['admin']);
        $this->assertNotNull($currentInvoice);

        $companyService = app(CompanyDetailService::class);
        $company = $companyService->current();
        $invoiceService = app(CustomerInvoiceService::class);

        $paymentHistory = $invoiceService->getInvoicePaymentHistorySummary(
            $fixture['customer'],
            $currentInvoice,
            3500.00
        );

        // Render Service Report Invoice HTML
        $invoiceHtml = view('reports.billing-document-pdf', [
            'report' => $report->load(['serviceVisit.worksite.district', 'serviceVisit.worksite.town', 'serviceVisit.complaint.customer.user', 'technician.user', 'materials', 'expenses']),
            'visit' => $visit,
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'company' => $company,
            'companyLogoDataUri' => null,
            'currency' => 'LKR',
            'documentType' => 'invoice',
            'documentLabel' => 'INVOICE',
            'documentNumber' => 'INV-000904',
            'issuedAt' => now($tz),
            'terms' => $company->invoice_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 3500.0,
            'grandTotal' => 3500.0,
            'paymentHistory' => $paymentHistory,
            'tz' => $tz,
        ])->render();

        $this->assertStringContainsString('INVOICE TOTAL', $invoiceHtml);
        $this->assertStringNotContainsString('GRAND TOTAL', $invoiceHtml);
        $this->assertStringContainsString('class="total-row invoice-total-highlight"', $invoiceHtml);
        $this->assertStringContainsString('INV-000901', $invoiceHtml);
        $this->assertStringContainsString('1,500.00', $invoiceHtml);
        $this->assertStringContainsString('INV-000902', $invoiceHtml);
        $this->assertStringContainsString('4,000.00', $invoiceHtml);
        $this->assertStringContainsString('INV-000903', $invoiceHtml);
        $this->assertStringContainsString('3,000.00', $invoiceHtml);
        // Latest invoice appears at the top of Previous outstanding invoices table
        $this->assertLessThan(strpos($invoiceHtml, 'INV-000902'), strpos($invoiceHtml, 'INV-000903'));
        $this->assertLessThan(strpos($invoiceHtml, 'INV-000901'), strpos($invoiceHtml, 'INV-000902'));
        // Total Due = 3,500 + 1,500 + 4,000 + 3,000 = 12,000.00
        $this->assertStringContainsString('TOTAL AMOUNT DUE', $invoiceHtml);
        $this->assertStringContainsString('12,000.00', $invoiceHtml);
        // Most recent payment = 1,000.00
        $this->assertStringContainsString('Most Recent Payment', $invoiceHtml);
        $this->assertStringContainsString('1,000.00', $invoiceHtml);
        // Warranty & responsibility terms
        $this->assertStringContainsString('Warranty', $invoiceHtml);
        $this->assertStringContainsString('Responsibility information.', $invoiceHtml);
        $this->assertStringContainsString('The warranty for the camera is two years.', $invoiceHtml);
        $this->assertStringContainsString('One year for maintenance.', $invoiceHtml);
        $this->assertStringContainsString('Not responsible for natural causes or causes due to manipulation.', $invoiceHtml);
        $this->assertStringContainsString('We are not responsible for damages caused by electric shock or over voltage.', $invoiceHtml);
        $this->assertStringContainsString('For maintenance work related to the second year, fees related to that period will be charged.', $invoiceHtml);
        $this->assertStringContainsString('I have read and understood the above information carefully.', $invoiceHtml);
        $this->assertStringContainsString('I agree with this statement', $invoiceHtml);

        // Render Quotation HTML -> keeps GRAND TOTAL and omits payment history
        $quotationHtml = view('reports.billing-document-pdf', [
            'report' => $report,
            'visit' => $visit,
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'company' => $company,
            'companyLogoDataUri' => null,
            'currency' => 'LKR',
            'documentType' => 'quotation',
            'documentLabel' => 'QUOTATION',
            'documentNumber' => 'QTN-000904',
            'issuedAt' => now($tz),
            'terms' => $company->quotation_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 3500.0,
            'grandTotal' => 3500.0,
            'paymentHistory' => null,
            'tz' => $tz,
        ])->render();

        $this->assertStringContainsString('GRAND TOTAL', $quotationHtml);
        $this->assertStringNotContainsString('INVOICE TOTAL', $quotationHtml);
        $this->assertStringNotContainsString('class="total-row invoice-total-highlight"', $quotationHtml);
        $this->assertStringNotContainsString('TOTAL AMOUNT DUE', $quotationHtml);
        $this->assertStringNotContainsString('Responsibility information.', $quotationHtml);

        // Render Direct Billing Invoice HTML
        $directDoc = DirectBillingDocument::query()->create([
            'customer_mode' => 'existing',
            'customer_id' => $fixture['customer']->id,
            'worksite_id' => $fixture['worksite']->id,
            'technician_id' => $fixture['technician']->id,
            'created_by_user_id' => $fixture['admin']->id,
            'customer_name' => $fixture['customerUser']->name,
            'title' => 'Direct Camera Sale',
            'document_type' => 'invoice',
            'invoice_number' => 'INV-000905',
            'invoice_generated_at' => now($tz),
            'issued_at' => now($tz),
            'materials_total' => 0,
            'expenses_total' => 1500.00,
            'grand_total' => 1500.00,
        ]);
        $directInvoice = $invoiceService->syncFromDirectBillingDocument($directDoc, $fixture['admin']);
        $directHistory = $invoiceService->getInvoicePaymentHistorySummary($fixture['customer'], $directInvoice, 1500.00);

        $directHtml = view('reports.direct-billing-document-pdf', [
            'document' => $directDoc->load(['customer.user', 'worksite', 'technician.user', 'createdBy', 'materials', 'expenses']),
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'company' => $company,
            'companyLogoDataUri' => null,
            'currency' => 'LKR',
            'documentType' => 'invoice',
            'documentLabel' => 'INVOICE',
            'documentNumber' => 'INV-000905',
            'issuedAt' => now($tz),
            'terms' => $company->invoice_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 1500.0,
            'grandTotal' => 1500.0,
            'paymentHistory' => $directHistory,
            'tz' => $tz,
        ])->render();

        $this->assertStringContainsString('INVOICE TOTAL', $directHtml);
        $this->assertStringNotContainsString('GRAND TOTAL', $directHtml);
        $this->assertStringContainsString('TOTAL AMOUNT DUE', $directHtml);
        $this->assertStringContainsString('13,500.00', $directHtml);
        $this->assertStringContainsString('Most Recent Payment', $directHtml);
        $this->assertStringContainsString('1,000.00', $directHtml);
        // Warranty & responsibility terms on direct billing invoice
        $this->assertStringContainsString('Responsibility information.', $directHtml);
        $this->assertStringContainsString('The warranty for the camera is two years.', $directHtml);
        $this->assertStringContainsString('One year for maintenance.', $directHtml);
        $this->assertStringContainsString('Not responsible for natural causes or causes due to manipulation.', $directHtml);
        $this->assertStringContainsString('We are not responsible for damages caused by electric shock or over voltage.', $directHtml);
        $this->assertStringContainsString('For maintenance work related to the second year, fees related to that period will be charged.', $directHtml);
        $this->assertStringContainsString('I have read and understood the above information carefully.', $directHtml);
        $this->assertStringContainsString('I agree with this statement', $directHtml);
        $this->assertNotNull($invOld2);
    }

    public function test_company_logo_from_public_path_renders_in_all_pdf_formats(): void
    {
        $fixture = $this->createBaseFixture();
        $tz = config('app.timezone', 'Asia/Colombo');

        $companyService = app(CompanyDetailService::class);
        $company = $companyService->current();
        $company->update(['logo_path' => 'public\\images\\logos\\logo.png']);
        $company->refresh();

        $logoDataUri = $companyService->logoDataUri($company);
        $this->assertNotNull($logoDataUri);
        $this->assertStringStartsWith('data:image/png;base64,', $logoDataUri);

        $logoUrl = $companyService->logoUrl($company);
        $this->assertNotNull($logoUrl);
        $this->assertStringEndsWith('/images/logos/logo.png', $logoUrl);

        $visit = $this->createVisit($fixture, 'VST-000950');
        $report = ServiceReport::query()->create([
            'report_number' => 'RPT-000950',
            'service_visit_id' => $visit->id,
            'technician_id' => $fixture['technician']->id,
            'technician_name_snapshot' => $fixture['techUser']->name,
            'problem_description' => 'Camera alignment issue.',
            'work_performed' => 'Aligned camera and tested feed.',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now($tz),
            'billing_document_type' => 'invoice',
            'billing_document_number' => 'INV-000950',
            'billing_document_generated_at' => now($tz),
            'quotation_number' => 'QTN-000950',
            'quotation_generated_at' => now($tz),
            'invoice_number' => 'INV-000950',
            'invoice_generated_at' => now($tz),
        ]);
        $report->expenses()->create([
            'service_visit_id' => $visit->id,
            'expense_name' => 'Service Charge',
            'price' => 2500.00,
        ]);

        $directDoc = DirectBillingDocument::query()->create([
            'customer_mode' => 'existing',
            'customer_id' => $fixture['customer']->id,
            'worksite_id' => $fixture['worksite']->id,
            'technician_id' => $fixture['technician']->id,
            'created_by_user_id' => $fixture['admin']->id,
            'customer_name' => $fixture['customerUser']->name,
            'title' => 'Direct Sale',
            'document_type' => 'invoice',
            'invoice_number' => 'INV-000951',
            'invoice_generated_at' => now($tz),
            'issued_at' => now($tz),
            'materials_total' => 0,
            'expenses_total' => 1000.00,
            'grand_total' => 1000.00,
        ]);

        $loadedReport = $report->load(['serviceVisit.worksite.district', 'serviceVisit.worksite.town', 'serviceVisit.complaint.customer.user', 'technician.user', 'materials', 'expenses']);
        $loadedDirect = $directDoc->load(['customer.user', 'worksite', 'technician.user', 'createdBy', 'materials', 'expenses']);

        $commonVars = [
            'company' => $company,
            'companyLogoDataUri' => $logoDataUri,
            'currency' => 'LKR',
            'tz' => $tz,
        ];

        $invoiceHtml = view('reports.billing-document-pdf', $commonVars + [
            'report' => $loadedReport,
            'visit' => $visit,
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'documentType' => 'invoice',
            'documentLabel' => 'INVOICE',
            'documentNumber' => 'INV-000950',
            'issuedAt' => now($tz),
            'terms' => $company->invoice_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 2500.0,
            'grandTotal' => 2500.0,
            'paymentHistory' => null,
        ])->render();
        $quotationHtml = view('reports.billing-document-pdf', $commonVars + [
            'report' => $loadedReport,
            'visit' => $visit,
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'documentType' => 'quotation',
            'documentLabel' => 'QUOTATION',
            'documentNumber' => 'QTN-000950',
            'issuedAt' => now($tz),
            'terms' => $company->quotation_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 2500.0,
            'grandTotal' => 2500.0,
            'paymentHistory' => null,
        ])->render();
        $directHtml = view('reports.direct-billing-document-pdf', $commonVars + [
            'document' => $loadedDirect,
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'documentType' => 'invoice',
            'documentLabel' => 'INVOICE',
            'documentNumber' => 'INV-000951',
            'issuedAt' => now($tz),
            'terms' => $company->invoice_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 1000.0,
            'grandTotal' => 1000.0,
            'paymentHistory' => null,
        ])->render();
        $reportHtml = view('reports.pdf', $commonVars + [
            'report' => $loadedReport,
            'visit' => $visit,
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'beforeImages' => [],
            'afterImages' => [],
            'signatureDataUri' => null,
            'companyName' => $company->company_name,
        ])->render();

        foreach ([$invoiceHtml, $quotationHtml, $directHtml, $reportHtml] as $html) {
            $this->assertStringContainsString('<img src="data:image/png;base64,', $html);
        }

        // Verify DomPDF renders actual PDF bytes for all 4 formats
        $pdfService = app(ServiceReportPdfService::class);
        $this->assertStringStartsWith('%PDF-', $pdfService->buildPdf($report)->output());
        $this->assertStringStartsWith('%PDF-', $pdfService->buildBillingDocumentPdf($report, 'invoice')->output());
        $this->assertStringStartsWith('%PDF-', $pdfService->buildBillingDocumentPdf($report, 'quotation')->output());
        $this->assertStringStartsWith('%PDF-', $pdfService->buildDirectBillingDocumentPdf($directDoc, 'invoice')->output());
    }

    public function test_existing_outstanding_create_edit_display_and_priority_fifo_settlement(): void
    {
        $fixture = $this->createBaseFixture();
        $tz = config('app.timezone', 'Asia/Colombo');

        // 1) Admin creates customer with existing_outstanding_amount = 2,500.00
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.store'), [
                'name' => 'Opening Balance Customer',
                'email' => 'opening@example.lk',
                'phone' => '0779998877',
                'password' => 'Secret1234',
                'password_confirmation' => 'Secret1234',
                'customer_type' => 'business',
                'company_name' => 'Opening Corp',
                'existing_outstanding_amount' => 2500.00,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $customer = Customer::query()->whereHas('user', fn ($q) => $q->where('email', 'opening@example.lk'))->firstOrFail();
        $this->assertEquals(2500.00, (float) $customer->existing_outstanding_amount);
        $this->assertEquals(0.00, (float) $customer->existing_outstanding_paid);
        $this->assertEquals(2500.00, (float) $customer->existing_outstanding_remaining);

        // 2) Admin edits existing_outstanding_amount up to 3,000.00
        $this->actingAs($fixture['admin'])
            ->put(route('admin.customers.update', $customer), [
                'name' => 'Opening Balance Customer',
                'email' => 'opening@example.lk',
                'phone' => '0779998877',
                'customer_type' => 'business',
                'company_name' => 'Opening Corp',
                'existing_outstanding_amount' => 3000.00,
            ])
            ->assertRedirect(route('admin.customers.show', $customer));

        $customer->refresh();
        $this->assertEquals(3000.00, (float) $customer->existing_outstanding_amount);
        $this->assertEquals(3000.00, (float) $customer->existing_outstanding_remaining);

        // Create 2 open invoices for this customer
        $invOld = CustomerInvoice::query()->create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-001001',
            'invoice_amount' => 2000.00,
            'paid_amount' => 0.00,
            'remaining_amount' => 2000.00,
            'payment_status' => 'unpaid',
            'issued_at' => now($tz)->subDays(15),
            'created_by_user_id' => $fixture['admin']->id,
        ]);
        $invNew = CustomerInvoice::query()->create([
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-001002',
            'invoice_amount' => 3000.00,
            'paid_amount' => 0.00,
            'remaining_amount' => 3000.00,
            'payment_status' => 'unpaid',
            'issued_at' => now($tz)->subDays(2),
            'created_by_user_id' => $fixture['admin']->id,
        ]);

        // Customer index & Outstanding page include Existing Outstanding (total 8,000.00) and render it below the invoice list
        $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.index', ['search' => 'Opening Corp']))
            ->assertOk()
            ->assertSee('8,000.00');

        $outstandingResponse = $this->actingAs($fixture['admin'])
            ->get(route('admin.customers.outstanding', $customer))
            ->assertOk()
            ->assertSee('INV-001001')
            ->assertSee('INV-001002')
            ->assertSee('Existing Outstanding (Opening Balance)')
            ->assertSee('8,000.00');
        $html = $outstandingResponse->getContent();
        $this->assertLessThan(
            strpos($html, 'Existing Outstanding (Opening Balance)'),
            strpos($html, 'INV-001001')
        );

        // 3) Individual partial payment of 500.00 on Existing Outstanding
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.existing-outstanding.pay', $customer), ['amount' => 500.00])
            ->assertRedirect()
            ->assertSessionHas('success');

        $customer->refresh();
        $this->assertEquals(500.00, (float) $customer->existing_outstanding_paid);
        $this->assertEquals(2500.00, (float) $customer->existing_outstanding_remaining);

        // Cannot lower existing_outstanding_amount below paid amount (500.00)
        $this->actingAs($fixture['admin'])
            ->put(route('admin.customers.update', $customer), [
                'name' => 'Opening Balance Customer',
                'email' => 'opening@example.lk',
                'phone' => '0779998877',
                'customer_type' => 'business',
                'company_name' => 'Opening Corp',
                'existing_outstanding_amount' => 400.00,
            ])
            ->assertSessionHasErrors('existing_outstanding_amount');

        // 4) FIFO Auto-Settle 4,000.00 -> pays Existing Outstanding (2,500) FIRST, then INV-001001 (1,500), leaves INV-001002 untouched
        $this->actingAs($fixture['admin'])
            ->post(route('admin.customers.outstanding.settle', $customer), ['amount' => 4000.00])
            ->assertRedirect()
            ->assertSessionHas('success');

        $customer->refresh();
        $invOld->refresh();
        $invNew->refresh();

        $this->assertEquals(3000.00, (float) $customer->existing_outstanding_paid);
        $this->assertEquals(0.00, (float) $customer->existing_outstanding_remaining);
        $this->assertSame('paid', $customer->existingOutstandingStatus());

        $this->assertEquals(1500.00, (float) $invOld->paid_amount);
        $this->assertEquals(500.00, (float) $invOld->remaining_amount);
        $this->assertSame('partial', $invOld->payment_status);

        $this->assertEquals(0.00, (float) $invNew->paid_amount);
        $this->assertEquals(3000.00, (float) $invNew->remaining_amount);
        $this->assertSame('unpaid', $invNew->payment_status);

        $lastPayment = app(CustomerInvoiceService::class)->getLatestPaymentSummary($customer);
        $this->assertNotNull($lastPayment);
        $this->assertEquals(4000.00, $lastPayment['amount']);
        $this->assertSame(['Existing Outstanding', 'INV-001001'], $lastPayment['invoice_numbers']);

        // 5) Invoice PDF history includes remaining Existing Outstanding in Previous outstanding invoices & TOTAL AMOUNT DUE
        $customer->update([
            'existing_outstanding_amount' => 4500.00,
            'existing_outstanding_remaining' => 1500.00,
        ]);
        $history = app(CustomerInvoiceService::class)->getInvoicePaymentHistorySummary($customer->fresh(), $invNew, 3000.00);
        $this->assertEquals(1500.00, $history['existing_outstanding_remaining']);
        $this->assertEquals(2000.00, $history['previous_outstanding_total']); // 500 (invOld) + 1500 (existing)
        $this->assertEquals(5000.00, $history['total_amount_due']); // 3000 (invNew) + 2000 (prev)
    }

    private function createDirectCustomerInvoice(
        array $fixture,
        string $invoiceNumber,
        float $amount,
        \Illuminate\Support\Carbon $issuedAt
    ): CustomerInvoice {
        return CustomerInvoice::query()->create([
            'customer_id' => $fixture['customer']->id,
            'invoice_number' => $invoiceNumber,
            'invoice_amount' => $amount,
            'paid_amount' => 0.00,
            'remaining_amount' => $amount,
            'payment_status' => 'unpaid',
            'issued_at' => $issuedAt,
            'created_by_user_id' => $fixture['admin']->id,
        ]);
    }
}
