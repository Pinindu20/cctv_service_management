<?php

namespace Tests\Feature;

use App\Enums\CustomerType;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\DirectBillingDocument;
use App\Models\District;
use App\Models\Expense;
use App\Models\Material;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use Database\Seeders\CompanyDetailSeeder;
use Database\Seeders\ExpenseSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DirectBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            GeoLocationSeeder::class,
            TechnicianPositionSeeder::class,
            ExpenseSeeder::class,
            CompanyDetailSeeder::class,
        ]);
    }

    private function createTechnician(TechnicianApprovalStatus $status = TechnicianApprovalStatus::Approved): array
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
            'employee_code' => 'TECH-'.random_int(1000, 9999),
            'nic' => '199'.random_int(100000000, 999999999),
            'address' => 'Colombo',
            'approval_status' => $status,
            'approved_at' => $status === TechnicianApprovalStatus::Approved ? now() : null,
            'is_available_for_dispatch' => true,
        ]);

        return [$user, $profile];
    }

    private function createCustomer(): Customer
    {
        $user = User::factory()->withRole(UserRole::Customer)->create([
            'name' => 'Kamal Perera',
            'email' => 'kamal-'.random_int(100, 999).'@example.com',
            'phone' => '0771234567',
            'is_active' => true,
        ]);

        return Customer::query()->create([
            'user_id' => $user->id,
            'customer_code' => 'CUS-'.random_int(100000, 999999),
            'customer_type' => CustomerType::Individual,
            'billing_address' => '42 Galle Road, Colombo',
        ]);
    }

    private function createCatalogMaterial(): Material
    {
        return Material::query()->create([
            'name' => 'Cat6 Outdoor Cable',
            'part_code' => 'CAB-CAT6-OUT',
            'default_unit' => 'meters',
            'default_unit_cost' => 185.00,
            'is_active' => true,
        ]);
    }

    public function test_web_technician_can_create_walk_in_invoice_and_download_pdf(): void
    {
        [$techUser] = $this->createTechnician();
        $material = $this->createCatalogMaterial();

        $this->actingAs($techUser)
            ->get(route('technician.billing.index'))
            ->assertOk()
            ->assertSee('Direct Billing');

        $response = $this->actingAs($techUser)->post(route('technician.billing.store'), [
            'document_type' => 'invoice',
            'customer_mode' => 'walk_in',
            'customer_name' => 'Sunil Walk-in',
            'customer_phone' => '0719988776',
            'title' => 'Counter Sale & Cable Cut',
            'materials' => [
                [
                    'material_id' => $material->id,
                    'material_name' => $material->name,
                    'part_code' => $material->part_code,
                    'quantity' => 10,
                    'unit' => 'meters',
                    'unit_cost' => 200,
                ],
            ],
            'expenses' => [
                [
                    'expense_name' => 'Quick Repair Fee',
                    'price' => 500,
                ],
            ],
        ]);

        $response->assertRedirect(route('technician.billing.index'));
        $doc = DirectBillingDocument::query()->firstOrFail();

        $this->assertSame('walk_in', $doc->customer_mode);
        $this->assertNull($doc->customer_id);
        $this->assertNotNull($doc->invoice_number);
        $this->assertEquals(2500.00, (float) $doc->grand_total);
        $this->assertDatabaseCount('customer_invoices', 0);

        $pdf = $this->actingAs($techUser)->get(route('technician.billing.download', [
            'document' => $doc,
            'type' => 'invoice',
        ]));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
    }

    public function test_web_existing_customer_invoice_syncs_to_outstanding_and_accepts_payment(): void
    {
        [$techUser] = $this->createTechnician();
        $customer = $this->createCustomer();
        $expense = Expense::query()->firstOrFail();

        $this->actingAs($techUser)->post(route('technician.billing.store'), [
            'document_type' => 'invoice',
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'title' => 'Direct Repair Without Complaint',
            'materials' => [],
            'expenses' => [
                [
                    'expense_id' => $expense->id,
                    'expense_name' => $expense->name,
                    'price' => 3500,
                ],
            ],
        ])->assertRedirect(route('technician.billing.index'));

        $doc = DirectBillingDocument::query()->firstOrFail();
        $invoice = CustomerInvoice::query()
            ->where('direct_billing_document_id', $doc->id)
            ->firstOrFail();

        $this->assertNull($invoice->service_report_id);
        $this->assertSame($customer->id, $invoice->customer_id);
        $this->assertEquals(3500.00, (float) $invoice->remaining_amount);

        // Appears on Customer Outstanding screen & serves PDF
        $this->actingAs($techUser)
            ->get(route('technician.customers.outstanding', $customer))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('Direct Sale / Billing');

        $pdf = $this->actingAs($techUser)->get(route('technician.customers.invoices.download', [
            'customer' => $customer,
            'invoice' => $invoice,
        ]));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));

        // Record partial payment
        $this->actingAs($techUser)->post(route('technician.customers.invoices.pay', [
            'customer' => $customer,
            'invoice' => $invoice,
        ]), ['amount' => 1500])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('partial', $invoice->payment_status);
        $this->assertEquals(1500.00, (float) $invoice->paid_amount);
        $this->assertEquals(2000.00, (float) $invoice->remaining_amount);
    }

    public function test_api_walk_in_quotation_and_existing_quotation_convert_to_invoice(): void
    {
        [$techUser] = $this->createTechnician();
        $customer = $this->createCustomer();
        Sanctum::actingAs($techUser);

        // Walk-in quotation
        $walkInRes = $this->postJson('/api/v1/technician/direct-billing', [
            'document_type' => 'quotation',
            'customer_mode' => 'walk_in',
            'title' => 'Walk-in DVR Quote',
            'materials' => [
                [
                    'material_name' => 'BNC Connector',
                    'quantity' => 4,
                    'unit' => 'pcs',
                    'unit_cost' => 150,
                    'save_to_catalog' => true,
                ],
            ],
            'expenses' => [],
        ])->assertCreated();

        $walkInId = $walkInRes->json('data.id');
        $this->assertTrue($walkInRes->json('data.has_quotation'));
        $this->assertFalse($walkInRes->json('data.has_invoice'));
        $this->assertDatabaseHas('materials', ['name' => 'BNC Connector']);

        $this->get("/api/v1/technician/direct-billing/{$walkInId}/pdf?type=quotation")
            ->assertOk();

        // Existing customer quotation -> convert to invoice
        $existingRes = $this->postJson('/api/v1/technician/direct-billing', [
            'document_type' => 'quotation',
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'title' => 'Additional Camera Quote',
            'materials' => [],
            'expenses' => [
                [
                    'expense_name' => 'Camera Setup',
                    'price' => 4200,
                ],
            ],
        ])->assertCreated();

        $docId = $existingRes->json('data.id');
        $this->assertDatabaseCount('customer_invoices', 0);

        $convertRes = $this->postJson("/api/v1/technician/direct-billing/{$docId}/generate", [
            'type' => 'invoice',
        ])->assertOk();

        $this->assertTrue($convertRes->json('data.has_invoice'));
        $this->assertEquals(4200.00, (float) $convertRes->json('data.customer_invoice.remaining_amount'));

        // Outstanding API exposes direct_billing_document_id & PDF URL
        $outRes = $this->getJson("/api/v1/technician/customers/{$customer->id}/outstanding")->assertOk();
        $this->assertSame($docId, $outRes->json('data.invoices.0.direct_billing_document_id'));
        $this->assertTrue($outRes->json('data.invoices.0.is_direct'));
    }

    public function test_validation_and_unapproved_technician_authorization(): void
    {
        [$approvedTech] = $this->createTechnician(TechnicianApprovalStatus::Approved);
        Sanctum::actingAs($approvedTech);

        $this->postJson('/api/v1/technician/direct-billing', [
            'document_type' => 'invoice',
            'customer_mode' => 'walk_in',
            'title' => 'Empty Bill',
            'materials' => [],
            'expenses' => [],
        ])->assertUnprocessable();

        [$pendingTech] = $this->createTechnician(TechnicianApprovalStatus::Pending);
        Sanctum::actingAs($pendingTech);

        $this->getJson('/api/v1/technician/direct-billing')->assertForbidden();
    }
}
