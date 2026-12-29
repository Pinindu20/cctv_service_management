<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Models\Bank;
use App\Models\BankDetail;
use App\Models\CompanyDetail;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\DirectBillingDocument;
use App\Models\DirectBillingExpense;
use App\Models\District;
use App\Models\ServiceReport;
use App\Models\ServiceReportExpense;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\BankDetailService;
use App\Services\CompanyDetailService;
use Database\Seeders\BankAndBranchSeeder;
use Database\Seeders\CompanyDetailSeeder;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ComplaintSubmissionAndInvoiceBankDetailsTest extends TestCase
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
            BankAndBranchSeeder::class,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function createFixture(): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->where('slug', 'cctv')->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $normalPriority = ComplaintPriority::query()->where('code', 'normal')->firstOrFail();

        $admin = User::factory()->withRole(UserRole::Admin)->create(['is_active' => true]);
        $customerUser = User::factory()->withRole(UserRole::Customer)->create(['is_active' => true, 'name' => 'Kamal Perera']);
        $customer = Customer::query()->create(['user_id' => $customerUser->id, 'customer_code' => 'CUS-000701']);
        $worksite = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000701',
            'site_name' => 'Kandy Branch',
            'address_line_1' => '55 Peradeniya Rd',
            'contact_number' => '0779998888',
        ]);

        $techUser = User::factory()->withRole(UserRole::Technician)->create(['is_active' => true, 'name' => 'Sahan Silva']);
        $technician = Technician::query()->create([
            'user_id' => $techUser->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000701',
            'nic' => '199112345678',
            'address' => 'Kandy',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'is_available_for_dispatch' => true,
        ]);

        $complaint = Complaint::query()->create([
            'complaint_number' => 'CMP-000701',
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'reported_by_user_id' => $customerUser->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $normalPriority->id,
            'title' => 'Camera maintenance check',
            'description' => null,
            'current_status' => ComplaintStatus::Completed,
            'is_open_for_acceptance' => false,
        ]);

        $visit = ServiceVisit::query()->create([
            'visit_number' => 'VST-000701',
            'complaint_id' => $complaint->id,
            'technician_id' => $technician->id,
            'worksite_id' => $worksite->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now($tz)->subDay(),
            'scheduled_end_at' => now($tz)->subDay()->addHour(),
            'status' => ServiceVisitStatus::Completed,
        ]);

        $report = ServiceReport::query()->create([
            'report_number' => 'RPT-000701',
            'service_visit_id' => $visit->id,
            'technician_id' => $technician->id,
            'technician_name_snapshot' => $techUser->name,
            'problem_description' => 'Checkup',
            'diagnosis' => 'OK',
            'work_performed' => 'Cleaned lenses',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now($tz)->subDay(),
            'quotation_number' => 'QTN-000701',
            'quotation_generated_at' => now($tz)->subDay(),
            'invoice_number' => 'INV-000701',
            'invoice_generated_at' => now($tz),
            'billing_document_type' => 'invoice',
            'billing_document_number' => 'INV-000701',
            'billing_document_generated_at' => now($tz),
        ]);

        ServiceReportExpense::query()->create([
            'service_visit_id' => $visit->id,
            'service_report_id' => $report->id,
            'expense_name' => 'Inspection Charge',
            'price' => 2500.00,
        ]);

        $directDoc = DirectBillingDocument::query()->create([
            'technician_id' => $technician->id,
            'created_by_user_id' => $techUser->id,
            'customer_id' => $customer->id,
            'worksite_id' => $worksite->id,
            'customer_mode' => 'existing',
            'customer_name' => $customerUser->name,
            'title' => 'Power Supply Replacement',
            'document_type' => 'invoice',
            'quotation_number' => 'QTN-000702',
            'quotation_generated_at' => now($tz)->subDay(),
            'invoice_number' => 'INV-000702',
            'invoice_generated_at' => now($tz),
            'materials_subtotal' => 0.00,
            'expenses_subtotal' => 3000.00,
            'grand_total' => 3000.00,
            'issued_at' => now($tz),
        ]);

        DirectBillingExpense::query()->create([
            'direct_billing_document_id' => $directDoc->id,
            'expense_name' => 'Service Fee',
            'price' => 3000.00,
        ]);

        return compact(
            'admin',
            'customerUser',
            'customer',
            'worksite',
            'technician',
            'category',
            'serviceType',
            'normalPriority',
            'complaint',
            'visit',
            'report',
            'directDoc',
            'tz',
        );
    }

    public function test_web_submit_complaint_form_has_optional_description_and_auto_selected_normal_priority(): void
    {
        $fixture = $this->createFixture();
        $normal = $fixture['normalPriority'];

        $response = $this->actingAs($fixture['customerUser'])
            ->get(route('customer.complaints.create'));

        $response->assertOk()
            ->assertSee('Detailed Description (Optional)')
            ->assertSee("Normal (SLA: {$normal->sla_resolution_hours}h)")
            ->assertSee('value="'.$normal->id.'" selected', false);

        // Description textarea must not have required attribute
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<textarea[^>]*name="description"[^>]*>/s', $html);
        preg_match('/<textarea[^>]*name="description"[^>]*>/s', $html, $matches);
        $this->assertStringNotContainsString('required', $matches[0]);

        // Submit complaint without description and without priority_id
        $this->actingAs($fixture['customerUser'])
            ->post(route('customer.complaints.store'), [
                'worksite_id' => $fixture['worksite']->id,
                'category_id' => $fixture['category']->id,
                'service_type_id' => $fixture['serviceType']->id,
                'title' => 'Gate camera offline',
                'description' => '   ',
            ])
            ->assertRedirect();

        $created = Complaint::query()->where('title', 'Gate camera offline')->firstOrFail();
        $this->assertNull($created->description);
        $this->assertSame($normal->id, $created->priority_id);
        $this->assertSame(48, $normal->sla_resolution_hours);

        // Show page renders cleanly with null description
        $this->actingAs($fixture['customerUser'])
            ->get(route('customer.complaints.show', $created))
            ->assertOk()
            ->assertSee('Gate camera offline');
    }

    public function test_api_priorities_mark_normal_as_default_and_submit_accepts_optional_description(): void
    {
        $fixture = $this->createFixture();
        $normal = $fixture['normalPriority'];

        $prioritiesResponse = $this->getJson('/api/v1/complaint-priorities')
            ->assertOk();

        $priorities = collect($prioritiesResponse->json('data'));
        $defaults = $priorities->where('is_default', true);
        $this->assertCount(1, $defaults);
        $this->assertSame($normal->id, $defaults->first()['id']);
        $this->assertSame('Normal', $defaults->first()['name']);
        $this->assertSame(48, $defaults->first()['sla_resolution_hours']);

        Sanctum::actingAs($fixture['customerUser']);

        $createResponse = $this->postJson('/api/v1/customer/complaints', [
            'worksite_id' => $fixture['worksite']->id,
            'category_id' => $fixture['category']->id,
            'service_type_id' => $fixture['serviceType']->id,
            'title' => 'No video feed on channel 2',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.priority.id', $normal->id)
            ->assertJsonPath('data.priority.name', 'Normal')
            ->assertJsonPath('data.description', null);

        $this->assertDatabaseHas('complaints', [
            'title' => 'No video feed on channel 2',
            'priority_id' => $normal->id,
            'description' => null,
        ]);
    }

    public function test_invoice_pdfs_show_only_default_company_bank_detail_and_quotations_omit_it(): void
    {
        $fixture = $this->createFixture();
        $company = app(CompanyDetailService::class)->current();
        $bankDetailService = app(BankDetailService::class);
        $tz = $fixture['tz'];

        $renderServiceReport = fn (string $type, ?\App\Models\BankDetail $defaultBankDetail): string => view('reports.billing-document-pdf', [
            'report' => $fixture['report']->load(['serviceVisit.worksite.district', 'serviceVisit.worksite.town', 'serviceVisit.complaint.customer.user', 'technician.user', 'materials', 'expenses']),
            'visit' => $fixture['visit'],
            'complaint' => $fixture['complaint'],
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'company' => $company,
            'companyLogoDataUri' => null,
            'currency' => 'LKR',
            'documentType' => $type,
            'documentLabel' => strtoupper($type),
            'documentNumber' => $type === 'invoice' ? 'INV-000701' : 'QTN-000701',
            'issuedAt' => now($tz),
            'terms' => $type === 'invoice' ? $company->invoice_terms : $company->quotation_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 2500.0,
            'grandTotal' => 2500.0,
            'paymentHistory' => null,
            'defaultBankDetail' => $type === 'invoice' ? $defaultBankDetail : null,
            'tz' => $tz,
        ])->render();

        $renderDirect = fn (string $type, ?\App\Models\BankDetail $defaultBankDetail): string => view('reports.direct-billing-document-pdf', [
            'document' => $fixture['directDoc']->load(['customer.user', 'worksite', 'technician.user', 'createdBy', 'materials', 'expenses']),
            'customer' => $fixture['customer'],
            'worksite' => $fixture['worksite'],
            'technician' => $fixture['technician'],
            'company' => $company,
            'companyLogoDataUri' => null,
            'currency' => 'LKR',
            'documentType' => $type,
            'documentLabel' => strtoupper($type),
            'documentNumber' => $type === 'invoice' ? 'INV-000702' : 'QTN-000702',
            'issuedAt' => now($tz),
            'terms' => $type === 'invoice' ? $company->invoice_terms : $company->quotation_terms,
            'materialsTotal' => 0.0,
            'expensesTotal' => 3000.0,
            'grandTotal' => 3000.0,
            'paymentHistory' => null,
            'defaultBankDetail' => $type === 'invoice' ? $defaultBankDetail : null,
            'tz' => $tz,
        ])->render();

        // Case 1: No bank details
        $this->assertStringNotContainsString('Bank Details for Payment', $renderServiceReport('invoice', $bankDetailService->defaultForCompany($company)));
        $this->assertStringNotContainsString('Bank Details for Payment', $renderDirect('invoice', $bankDetailService->defaultForCompany($company)));

        // Case 2: Only secondary (non-default) bank detail exists
        $boc = Bank::query()->where('code', '7010')->firstOrFail();
        $bocBranch = $boc->branches()->orderBy('name')->firstOrFail();
        $secondary = BankDetail::query()->create([
            'company_detail_id' => $company->id,
            'bank_id' => $boc->id,
            'branch_id' => $bocBranch->id,
            'account_number' => '111122223333',
            'account_holder_name' => 'Secondary Account Holder',
            'is_default' => false,
            'created_by_user_id' => $fixture['admin']->id,
            'updated_by_user_id' => $fixture['admin']->id,
        ]);

        $this->assertNull($bankDetailService->defaultForCompany($company));
        $this->assertStringNotContainsString('Bank Details for Payment', $renderServiceReport('invoice', $bankDetailService->defaultForCompany($company)));
        $this->assertStringNotContainsString('111122223333', $renderServiceReport('invoice', $bankDetailService->defaultForCompany($company)));
        $this->assertStringNotContainsString('Bank Details for Payment', $renderDirect('invoice', $bankDetailService->defaultForCompany($company)));

        // Case 3: Default + secondary bank details -> ONLY default shown on invoices; omitted on quotations
        $combank = Bank::query()->where('code', '7056')->firstOrFail();
        $combankBranch = $combank->branches()->orderBy('name')->firstOrFail();
        $default = BankDetail::query()->create([
            'company_detail_id' => $company->id,
            'bank_id' => $combank->id,
            'branch_id' => $combankBranch->id,
            'account_number' => '800987654321',
            'account_holder_name' => 'NetWatch Default Holder',
            'is_default' => true,
            'created_by_user_id' => $fixture['admin']->id,
            'updated_by_user_id' => $fixture['admin']->id,
        ]);

        $resolvedDefault = $bankDetailService->defaultForCompany($company);
        $this->assertNotNull($resolvedDefault);
        $this->assertSame($default->id, $resolvedDefault->id);

        foreach ([$renderServiceReport('invoice', $resolvedDefault), $renderDirect('invoice', $resolvedDefault)] as $invoiceHtml) {
            $this->assertStringContainsString('Bank Details for Payment', $invoiceHtml);
            $this->assertStringContainsString($combank->name, $invoiceHtml);
            $this->assertStringContainsString($combankBranch->name, $invoiceHtml);
            $this->assertStringContainsString('800987654321', $invoiceHtml);
            $this->assertStringContainsString('NetWatch Default Holder', $invoiceHtml);
            // Secondary bank detail must NOT appear
            $this->assertStringNotContainsString('111122223333', $invoiceHtml);
            $this->assertStringNotContainsString('Secondary Account Holder', $invoiceHtml);
        }

        // Quotations must omit bank details even when a default bank exists
        $this->assertStringNotContainsString('Bank Details for Payment', $renderServiceReport('quotation', null));
        $this->assertStringNotContainsString('800987654321', $renderServiceReport('quotation', null));
        $this->assertStringNotContainsString('Bank Details for Payment', $renderDirect('quotation', null));
        $this->assertStringNotContainsString('800987654321', $renderDirect('quotation', null));

        // Guard against passing a non-default model directly to the partial
        $this->assertStringNotContainsString('Bank Details for Payment', $renderServiceReport('invoice', $secondary));
    }
}
