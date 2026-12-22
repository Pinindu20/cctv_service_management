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
use App\Models\Material;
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
}
