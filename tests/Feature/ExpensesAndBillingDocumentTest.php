<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\CompanyDetail;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\DirectBillingDocument;
use App\Models\District;
use App\Models\Expense;
use App\Models\Material;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\CompanyDetailService;
use App\Services\DirectBillingService;
use Database\Seeders\CompanyDetailSeeder;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\ExpenseSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class ExpensesAndBillingDocumentTest extends TestCase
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
     * @return array{admin: User, customerUser: User, otherCustomerUser: User, techUser: User, complaint: Complaint, visit: ServiceVisit}
     */
    private function createActiveVisitFixture(): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $customerUser = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true, 'name' => 'Kamal Perera']);
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000100']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000100',
            'site_name' => 'Kandy Warehouse',
            'address_line_1' => '88 Peradeniya Rd',
            'contact_number' => '0771234567',
        ]);

        $otherCustomerUser = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true]);
        Customer::query()->create(['user_id' => $otherCustomerUser->id, 'customer_code' => 'CUS-000101']);

        $techUser = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true, 'name' => 'Sahan Silva']);
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000100',
            'nic' => '199112345678',
            'address' => 'Kandy',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'is_available_for_dispatch' => true,
        ]);

        $complaint = Complaint::query()->create([
            'complaint_number' => 'CMP-000100',
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'reported_by_user_id' => $customerUser->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'title' => 'Outdoor dome camera fault',
            'description' => 'Camera 3 feed lost power.',
            'current_status' => ComplaintStatus::InProgress,
            'is_open_for_acceptance' => false,
        ]);

        $visit = ServiceVisit::query()->create([
            'visit_number' => 'VST-000100',
            'complaint_id' => $complaint->id,
            'technician_id' => $technician->id,
            'worksite_id' => $worksite->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now($tz)->subHour(),
            'scheduled_end_at' => now($tz)->addHour(),
            'arrived_at' => now($tz)->subMinutes(45),
            'started_at' => now($tz)->subMinutes(30),
            'status' => ServiceVisitStatus::InProgress,
        ]);

        return compact('admin', 'customerUser', 'otherCustomerUser', 'techUser', 'complaint', 'visit');
    }

    public function test_admin_can_manage_expenses_and_company_details_and_sidebar_shows_expenses(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);

        $this->actingAs($admin)
            ->get(route('admin.expenses.index'))
            ->assertOk()
            ->assertSee('Expenses')
            ->assertSee('Transport & Fuel Charge');

        $this->actingAs($admin)
            ->post(route('admin.expenses.store'), [
                'name' => 'Parking Fee',
                'default_price' => 450.50,
                'description' => 'Town parking receipt.',
                'is_active' => 1,
            ])
            ->assertRedirect();

        $expense = Expense::query()->where('name', 'Parking Fee')->firstOrFail();
        $this->assertEquals(450.50, (float) $expense->default_price);

        $this->actingAs($admin)
            ->put(route('admin.expenses.update', $expense), [
                'name' => 'City Parking Fee',
                'default_price' => 600.00,
            ])
            ->assertRedirect();
        $this->assertSame('City Parking Fee', $expense->fresh()->name);

        $this->actingAs($admin)
            ->patch(route('admin.expenses.toggle', $expense))
            ->assertRedirect();
        $this->assertFalse($expense->fresh()->is_active);

        $this->actingAs($admin)
            ->delete(route('admin.expenses.destroy', $expense))
            ->assertRedirect();
        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);

        // Company details update
        $this->actingAs($admin)
            ->get(route('admin.company.edit'))
            ->assertOk()
            ->assertSee('NetWatch CCTV & Network Solutions');

        $this->actingAs($admin)
            ->put(route('admin.company.update'), [
                'company_name' => 'Apex Vision Technologies',
                'tagline' => 'Enterprise CCTV & Fiber Specialists',
                'address_line_1' => '99 Duplication Rd',
                'city' => 'Colombo 04',
                'phone' => '+94 11 999 8888',
                'email' => 'hello@apexvision.lk',
                'currency_symbol' => 'LKR',
                'quotation_terms' => 'Valid for 30 days.',
                'invoice_terms' => 'Net 15 days.',
            ])
            ->assertRedirect();

        $company = CompanyDetail::query()->firstOrFail();
        $this->assertSame('Apex Vision Technologies', $company->company_name);
        $this->assertSame('Enterprise CCTV & Fiber Specialists', $company->tagline);
    }

    public function test_technician_expenses_validation_and_billing_document_generation_web_and_api(): void
    {
        $fixture = $this->createActiveVisitFixture();
        $visit = $fixture['visit'];
        $techUser = $fixture['techUser'];
        $customerUser = $fixture['customerUser'];
        $otherCustomerUser = $fixture['otherCustomerUser'];

        $material = Material::query()->create([
            'name' => 'Cat6 Outdoor Cable',
            'part_code' => 'CAT6-OUT',
            'default_unit' => 'meters',
            'default_unit_cost' => 250.00,
            'is_active' => true,
        ]);

        // Add material via web
        $this->actingAs($techUser)
            ->post(route('technician.visits.materials.store', $visit), [
                'material_id' => $material->id,
                'quantity' => 10,
                'unit' => 'meters',
                'unit_cost' => 250.00,
            ])
            ->assertRedirect();

        // Missing price rejected
        $this->actingAs($techUser)
            ->post(route('technician.visits.expenses.store', $visit), [
                'expense_name' => 'Toll Fee',
            ])
            ->assertSessionHasErrors('price');

        // Add new expense saved to catalog via web
        $this->actingAs($techUser)
            ->post(route('technician.visits.expenses.store', $visit), [
                'expense_name' => 'Highway Toll Fee',
                'save_to_catalog' => 1,
                'price' => 500.00,
                'notes' => 'Southern Expressway',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('expenses', ['name' => 'Highway Toll Fee']);
        $this->assertDatabaseHas('service_report_expenses', [
            'service_visit_id' => $visit->id,
            'expense_name' => 'Highway Toll Fee',
            'price' => 500.00,
        ]);

        // Update company details to confirm dynamic PDF header replaces old hardcoded text
        app(CompanyDetailService::class)->update([
            'company_name' => 'SkyGuard Security Pvt Ltd',
            'tagline' => 'Certified Security & Network Integrators',
            'address_line_1' => '12 Main Street',
            'city' => 'Galle',
            'phone' => '+94 91 222 3333',
            'email' => 'billing@skyguard.lk',
            'currency_symbol' => 'LKR',
        ], $fixture['admin']);

        // Complete job with Quotation
        $response = $this->actingAs($techUser)
            ->post(route('technician.visits.complete', $visit), [
                'problem_description' => 'Camera 3 lost power.',
                'work_performed' => 'Replaced outdoor Cat6 cable and verified feed.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'quotation',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('open_billing_preview');

        $report = $visit->fresh('report.materials', 'report.expenses')->report;
        $this->assertNotNull($report);
        $this->assertSame('quotation', $report->billing_document_type);
        $this->assertSame('QTN-000001', $report->billing_document_number);
        $this->assertEquals(2500.00, $report->materialsTotal());
        $this->assertEquals(500.00, $report->expensesTotal());
        $this->assertEquals(3000.00, $report->grandTotal());

        // Render service report HTML directly to verify dynamic company header (no hardcoded subtitle)
        $company = app(CompanyDetailService::class)->current();
        $reportHtml = View::make('reports.pdf', [
            'report' => $report,
            'visit' => $visit,
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['complaint']->customer,
            'worksite' => $visit->worksite,
            'technician' => $visit->technician,
            'beforeImages' => [],
            'afterImages' => [],
            'signatureDataUri' => null,
            'company' => $company,
            'companyLogoDataUri' => null,
            'companyName' => $company->company_name,
            'tz' => 'Asia/Colombo',
        ])->render();

        $this->assertStringContainsString('SkyGuard Security Pvt Ltd', $reportHtml);
        $this->assertStringContainsString('Certified Security &amp; Network Integrators', $reportHtml);
        $this->assertStringNotContainsString('Official CCTV &amp; Network Field Service Report', $reportHtml);
        $this->assertStringContainsString('Highway Toll Fee', $reportHtml);

        // Render billing document HTML and assert required header, materials, expenses, and totals
        $billingHtml = View::make('reports.billing-document-pdf', [
            'report' => $report,
            'visit' => $visit,
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['complaint']->customer,
            'worksite' => $visit->worksite,
            'technician' => $visit->technician,
            'company' => $company,
            'companyLogoDataUri' => null,
            'currency' => 'LKR',
            'documentType' => 'quotation',
            'documentLabel' => 'QUOTATION',
            'documentNumber' => $report->billing_document_number,
            'terms' => $company->quotation_terms,
            'materialsTotal' => $report->materialsTotal(),
            'expensesTotal' => $report->expensesTotal(),
            'grandTotal' => $report->grandTotal(),
            'tz' => 'Asia/Colombo',
        ])->render();

        $this->assertStringContainsString('SkyGuard Security Pvt Ltd', $billingHtml);
        $this->assertStringContainsString('Kamal Perera', $billingHtml);
        $this->assertStringContainsString('Kandy Warehouse', $billingHtml);
        $this->assertStringContainsString('Cat6 Outdoor Cable', $billingHtml);
        $this->assertStringContainsString('Highway Toll Fee', $billingHtml);
        $this->assertStringContainsString('3,000.00', $billingHtml);

        // Customer web page displays quotation button & can preview/download PDF
        $this->actingAs($customerUser)
            ->get(route('customer.complaints.show', $fixture['complaint']))
            ->assertOk()
            ->assertSee('QTN-000001')
            ->assertSee('Highway Toll Fee');

        $this->actingAs($customerUser)
            ->get(route('customer.complaints.reports.billing-document.preview', [$fixture['complaint'], $report]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Another customer is denied via API (clear cached web guard from actingAs above)
        $this->app['auth']->forgetGuards();
        $otherToken = $otherCustomerUser->createToken('other')->plainTextToken;
        $this->withToken($otherToken)
            ->get("/api/v1/reports/{$report->id}/billing-document/pdf")
            ->assertForbidden();

        // Owning customer can fetch report PDF via API
        $this->app['auth']->forgetGuards();
        $custToken = $customerUser->createToken('cust')->plainTextToken;
        $this->withToken($custToken)
            ->get("/api/v1/reports/{$report->id}/billing-document/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_api_complete_job_supports_invoice_and_skip(): void
    {
        $fixture = $this->createActiveVisitFixture();
        $visit = $fixture['visit'];
        $techToken = $fixture['techUser']->createToken('tech')->plainTextToken;

        // Public lookups
        $this->getJson('/api/v1/expenses')->assertOk()->assertJsonFragment(['name' => 'Transport & Fuel Charge']);
        $this->getJson('/api/v1/company-details')->assertOk()->assertJsonFragment(['company_name' => 'NetWatch CCTV & Network Solutions']);

        // Add expense via API
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/visits/{$visit->id}/expenses", [
                'expense_name' => 'Ladder Hire',
                'save_to_catalog' => true,
                'price' => 1200,
            ])
            ->assertCreated()
            ->assertJsonPath('data.expense_name', 'Ladder Hire');

        // Complete via API with invoice
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/visits/{$visit->id}/complete", [
                'work_performed' => 'Mounted bracket and replaced power adapter.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ])
            ->assertCreated()
            ->assertJsonPath('data.billing_document_type', 'invoice')
            ->assertJsonPath('data.billing_document_number', 'INV-000001')
            ->assertJsonPath('data.expenses_total', 1200);
    }

    public function test_quotation_then_create_invoice_and_edit_items_across_web_and_api(): void
    {
        $fixture = $this->createActiveVisitFixture();
        $visit = $fixture['visit'];
        $admin = $fixture['admin'];
        $techUser = $fixture['techUser'];
        $customerUser = $fixture['customerUser'];

        $matA = Material::query()->create([
            'name' => 'Cat6 Patch Cord',
            'part_code' => 'CAT6-PC',
            'default_unit' => 'pcs',
            'default_unit_cost' => 300.00,
            'is_active' => true,
        ]);
        $matB = Material::query()->create([
            'name' => 'PoE Injector',
            'part_code' => 'POE-INJ',
            'default_unit' => 'pcs',
            'default_unit_cost' => 1500.00,
            'is_active' => true,
        ]);

        // Initial material & expense
        $this->actingAs($techUser)
            ->post(route('technician.visits.materials.store', $visit), [
                'material_id' => $matA->id,
                'quantity' => 2,
                'unit' => 'pcs',
                'unit_cost' => 300.00,
            ])
            ->assertRedirect();

        $this->actingAs($techUser)
            ->post(route('technician.visits.expenses.store', $visit), [
                'expense_name' => 'Site Visit Fee',
                'price' => 1000.00,
            ])
            ->assertRedirect();

        // Complete with Quotation first
        $this->actingAs($techUser)
            ->post(route('technician.visits.complete', $visit), [
                'problem_description' => 'Camera feed offline.',
                'work_performed' => 'Replaced patch cord and tested link.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'quotation',
            ])
            ->assertRedirect()
            ->assertSessionHas('open_billing_preview');

        $report = $visit->fresh('report.materials', 'report.expenses')->report;
        $this->assertTrue($report->hasQuotation());
        $this->assertFalse($report->hasInvoice());
        $this->assertSame('QTN-000001', $report->resolvedQuotationNumber());
        $this->assertEquals(1600.00, $report->grandTotal());

        // Customer is forbidden from generating Invoice or editing items
        $this->actingAs($customerUser);
        $this->app['auth']->forgetGuards();
        $custToken = $customerUser->createToken('cust-deny')->plainTextToken;
        $this->withToken($custToken)
            ->postJson("/api/v1/reports/{$report->id}/billing-document", ['type' => 'invoice'])
            ->assertForbidden();
        $this->withToken($custToken)
            ->putJson("/api/v1/reports/{$report->id}/billing-items", ['materials' => [], 'expenses' => []])
            ->assertForbidden();

        // Technician creates Invoice after Quotation (both coexist)
        $this->app['auth']->forgetGuards();
        $this->actingAs($techUser)
            ->post(route('technician.visits.billing-document.generate', $visit), ['type' => 'invoice'])
            ->assertRedirect()
            ->assertSessionHas('open_billing_preview');

        $report = $report->fresh('materials', 'expenses');
        $this->assertTrue($report->hasQuotation());
        $this->assertTrue($report->hasInvoice());
        $this->assertSame('QTN-000001', $report->resolvedQuotationNumber());
        $this->assertSame('INV-000001', $report->resolvedInvoiceNumber());

        // Technician edits materials & expenses via web PUT
        $existingMat = $report->materials->first();
        $existingExp = $report->expenses->first();
        $this->actingAs($techUser)
            ->put(route('technician.visits.billing-items.update', $visit), [
                'materials' => [
                    [
                        'id' => $existingMat->id,
                        'material_id' => $matA->id,
                        'material_name' => $matA->name,
                        'quantity' => 3,
                        'unit' => 'pcs',
                        'unit_cost' => 350.00,
                    ],
                    [
                        'material_id' => $matB->id,
                        'material_name' => $matB->name,
                        'quantity' => 1,
                        'unit' => 'pcs',
                        'unit_cost' => 1500.00,
                    ],
                ],
                'expenses' => [
                    [
                        'id' => $existingExp->id,
                        'expense_name' => 'Site Visit & Calibration Fee',
                        'price' => 1250.00,
                    ],
                ],
                'reopen_preview_type' => 'invoice',
            ])
            ->assertRedirect()
            ->assertSessionHas('open_billing_preview');

        $report = $report->fresh('materials', 'expenses');
        $this->assertEquals(2550.00, $report->materialsTotal());
        $this->assertEquals(1250.00, $report->expensesTotal());
        $this->assertEquals(3800.00, $report->grandTotal());

        // Both Quotation and Invoice PDFs return 200 for Customer and show on complaint page
        $this->actingAs($customerUser)
            ->get(route('customer.complaints.show', $fixture['complaint']))
            ->assertOk()
            ->assertSee('QTN-000001')
            ->assertSee('INV-000001');

        $this->actingAs($customerUser)
            ->get(route('customer.complaints.reports.billing-document.preview', [
                'complaint' => $fixture['complaint'],
                'report' => $report,
                'type' => 'quotation',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($customerUser)
            ->get(route('customer.complaints.reports.billing-document.preview', [
                'complaint' => $fixture['complaint'],
                'report' => $report,
                'type' => 'invoice',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Admin edits items via web PUT
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)
            ->put(route('admin.reports.billing-items.update', $report), [
                'materials' => [
                    [
                        'material_id' => $matB->id,
                        'material_name' => $matB->name,
                        'quantity' => 2,
                        'unit' => 'pcs',
                        'unit_cost' => 1600.00,
                    ],
                ],
                'expenses' => [
                    [
                        'expense_name' => 'Express Dispatch Fee',
                        'price' => 800.00,
                    ],
                ],
            ])
            ->assertRedirect();

        $report = $report->fresh('materials', 'expenses');
        $this->assertEquals(3200.00, $report->materialsTotal());
        $this->assertEquals(800.00, $report->expensesTotal());
        $this->assertEquals(4000.00, $report->grandTotal());

        // API PUT updates items and reflects totals in response
        $this->app['auth']->forgetGuards();
        $techToken = $techUser->createToken('tech-edit')->plainTextToken;
        $this->withToken($techToken)
            ->putJson("/api/v1/reports/{$report->id}/billing-items", [
                'materials' => [
                    [
                        'material_id' => $matA->id,
                        'material_name' => $matA->name,
                        'quantity' => 4,
                        'unit' => 'pcs',
                        'unit_cost' => 250.00,
                    ],
                ],
                'expenses' => [
                    [
                        'expense_name' => 'Transport Charge',
                        'price' => 600.00,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.has_quotation', true)
            ->assertJsonPath('data.has_invoice', true)
            ->assertJsonPath('data.quotation_number', 'QTN-000001')
            ->assertJsonPath('data.invoice_number', 'INV-000001')
            ->assertJsonPath('data.materials_total', 1000)
            ->assertJsonPath('data.expenses_total', 600)
            ->assertJsonPath('data.grand_total', 1600);
    }

    public function test_billing_buttons_require_items_and_invoice_first_blocks_later_quotation(): void
    {
        $fixture = $this->createActiveVisitFixture();
        $visit = $fixture['visit'];
        $admin = $fixture['admin'];
        $techUser = $fixture['techUser'];

        // 1) Visit with zero materials and zero expenses shows disabled Quotation & Invoice buttons
        $this->actingAs($techUser)
            ->get(route('technician.visits.show', $visit))
            ->assertOk()
            ->assertSee('Add at least one material or expense to enable Quotation or Invoice.')
            ->assertSee(':disabled="!hasBillingItems"', false);

        // Web attempt to complete with quotation or invoice is blocked
        $this->actingAs($techUser)
            ->post(route('technician.visits.complete', $visit), [
                'problem_description' => 'No feed.',
                'work_performed' => 'Reset camera power.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'quotation',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($visit->fresh()->report);

        $this->actingAs($techUser)
            ->post(route('technician.visits.complete', $visit), [
                'problem_description' => 'No feed.',
                'work_performed' => 'Reset camera power.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($visit->fresh()->report);

        // API attempt to complete with invoice returns 422 BILLING_ITEMS_REQUIRED
        $this->app['auth']->forgetGuards();
        $techToken = $techUser->createToken('tech-empty-items')->plainTextToken;
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/visits/{$visit->id}/complete", [
                'work_performed' => 'Reset camera power.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'BILLING_ITEMS_REQUIRED');

        // Completing with skip succeeds even with 0 materials & 0 expenses
        $this->withToken($techToken)
            ->postJson("/api/v1/technician/visits/{$visit->id}/complete", [
                'work_performed' => 'Reset camera power and verified online.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'skip',
            ])
            ->assertCreated()
            ->assertJsonPath('data.billing_document_type', null);

        // 2) Invoice created first blocks creating Quotation later (Service Report)
        $tz = config('app.timezone', 'Asia/Colombo');
        $visit2 = ServiceVisit::query()->create([
            'visit_number' => 'VST-000102',
            'complaint_id' => $fixture['complaint']->id,
            'technician_id' => $visit->technician_id,
            'worksite_id' => $visit->worksite_id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now($tz)->subHour(),
            'scheduled_end_at' => now($tz)->addHour(),
            'arrived_at' => now($tz)->subMinutes(45),
            'started_at' => now($tz)->subMinutes(30),
            'status' => ServiceVisitStatus::InProgress,
        ]);
        $techUser2 = $techUser;
        $admin2 = $admin;
        $this->app['auth']->forgetGuards();

        $this->actingAs($techUser2)
            ->post(route('technician.visits.expenses.store', $visit2), [
                'expense_name' => 'Service Callout',
                'price' => 1500.00,
            ])
            ->assertRedirect();

        $this->actingAs($techUser2)
            ->post(route('technician.visits.complete', $visit2), [
                'problem_description' => 'Offline camera.',
                'work_performed' => 'Re-terminated cable.',
                'resolution_outcome' => 'resolved',
                'billing_document_type' => 'invoice',
            ])
            ->assertRedirect();

        $report2 = $visit2->fresh('report')->report;
        $this->assertTrue($report2->hasInvoice());
        $this->assertFalse($report2->hasQuotation());

        // Neither Technician nor Admin page shows Create Quotation button
        $this->actingAs($techUser2)
            ->get(route('technician.visits.show', $visit2))
            ->assertOk()
            ->assertDontSee('Create Quotation');

        $this->actingAs($admin2)
            ->get(route('admin.reports.show', $report2))
            ->assertOk()
            ->assertDontSee('Create Quotation');

        // Web POST (Technician & Admin) & API POST to generate quotation are rejected
        $this->actingAs($techUser2)
            ->post(route('technician.visits.billing-document.generate', $visit2), ['type' => 'quotation'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($admin2)
            ->post(route('admin.reports.billing-document.generate', $report2), ['type' => 'quotation'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->app['auth']->forgetGuards();
        $techToken2 = $techUser2->createToken('tech-block-qtn')->plainTextToken;
        $this->withToken($techToken2)
            ->postJson("/api/v1/reports/{$report2->id}/billing-document", ['type' => 'quotation'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'QUOTATION_BLOCKED_AFTER_INVOICE');

        $this->assertFalse($report2->fresh()->hasQuotation());

        // 3) Direct Billing: Invoice created first also blocks Quotation later
        $directDoc = DirectBillingDocument::query()->create([
            'technician_id' => $visit2->technician_id,
            'created_by_user_id' => $techUser2->id,
            'customer_mode' => 'walk_in',
            'customer_name' => 'Walk-in Buyer',
            'title' => 'Quick Cable Sale',
            'document_type' => 'invoice',
            'invoice_number' => 'INV-009999',
            'invoice_generated_at' => now(),
            'materials_subtotal' => 0,
            'expenses_subtotal' => 1000,
            'grand_total' => 1000,
            'issued_at' => now(),
        ]);

        try {
            app(DirectBillingService::class)->generateDocumentType($directDoc, 'quotation', $techUser2);
            $this->fail('Expected DomainException when creating quotation after direct invoice.');
        } catch (DomainException $e) {
            $this->assertSame('QUOTATION_BLOCKED_AFTER_INVOICE', $e->errorCode);
            $this->assertSame(422, $e->statusCode);
        }
    }
}
