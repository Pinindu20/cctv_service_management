<?php

namespace Tests\Feature;

use App\Enums\AppointmentProposalStatus;
use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Models\Complaint;
use App\Models\ComplaintAppointmentProposal;
use App\Models\ComplaintAssignment;
use App\Models\ComplaintCategory;
use App\Models\ComplaintFeedback;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\AdminAnalyticsService;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class AdminAnalyticsTest extends TestCase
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

    public function test_non_admin_cannot_access_analytics_web_exports_or_api(): void
    {
        $customerUser = User::factory()->withRole(UserRole::Customer)->create();
        $techUser = User::factory()->withRole(UserRole::Technician)->create();

        $this->actingAs($customerUser)->get(route('admin.analytics.index'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.analytics.export.pdf'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.analytics.export.excel'))->assertForbidden();
        $this->actingAs($techUser)->get(route('admin.analytics.index'))->assertForbidden();

        Sanctum::actingAs($customerUser);
        $this->getJson('/api/v1/admin/analytics')->assertForbidden();
    }

    public function test_admin_analytics_computes_real_db_customer_technician_business_filters_and_exports(): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);

        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $districts = District::query()->orderBy('id')->take(2)->get();
        $districtA = $districts[0];
        $districtB = $districts[1];
        $townA = $districtA->towns()->firstOrFail();
        $townB = $districtB->towns()->firstOrFail();

        $position = TechnicianPosition::query()->firstOrFail();
        $categories = ComplaintCategory::query()->orderBy('id')->take(2)->get();
        $catA = $categories[0];
        $catB = $categories[1];
        $serviceTypeA = ComplaintServiceType::query()->where('category_id', $catA->id)->firstOrFail();
        $serviceTypeB = ComplaintServiceType::query()->where('category_id', $catB->id)->firstOrFail();

        $highPriority = ComplaintPriority::query()->where('code', 'high')->firstOrFail();
        $normalPriority = ComplaintPriority::query()->where('code', 'normal')->firstOrFail();

        // Two Customers
        $custUser1 = User::factory()->withRole(UserRole::Customer)->create(['name' => 'Alpha Holdings']);
        $customer1 = Customer::query()->create(['user_id' => $custUser1->id, 'customer_code' => 'CUS-000001']);
        $worksite1 = CustomerWorksite::query()->create([
            'customer_id' => $customer1->id,
            'district_id' => $districtA->id,
            'town_id' => $townA->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Alpha HQ Vault',
            'address_line_1' => '100 Main Rd',
        ]);
        $asset1 = CustomerAsset::query()->create([
            'worksite_id' => $worksite1->id,
            'asset_tag' => 'CAM-ALPHA-01',
            'asset_type' => 'IP Dome Camera',
            'brand' => 'Hikvision',
            'model' => 'DS-2CD2143G2',
            'status' => 'active',
        ]);

        $custUser2 = User::factory()->withRole(UserRole::Customer)->create(['name' => 'Beta Retail']);
        $customer2 = Customer::query()->create(['user_id' => $custUser2->id, 'customer_code' => 'CUS-000002']);
        $worksite2 = CustomerWorksite::query()->create([
            'customer_id' => $customer2->id,
            'district_id' => $districtB->id,
            'town_id' => $townB->id,
            'site_code' => 'SITE-000002',
            'site_name' => 'Beta Store',
            'address_line_1' => '220 Galle Rd',
        ]);

        // Approved Technician
        $techUser1 = User::factory()->withRole(UserRole::Technician)->create(['name' => 'Kasun Perera']);
        $tech1 = Technician::query()->create([
            'user_id' => $techUser1->id,
            'employee_code' => 'TECH-0001',
            'nic' => '199112345678',
            'address' => 'Colombo',
            'position_id' => $position->id,
            'district_id' => $districtA->id,
            'town_id' => $townA->id,
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_at' => $now->copy()->subDays(10),
            'is_available_for_dispatch' => true,
        ]);

        // Complaint 1: Completed in 4 hours, on asset1, high priority, assigned to tech1, rated 5
        $c1Created = $now->copy()->subHours(6);
        $c1Completed = $now->copy()->subHours(2);
        $complaint1 = Complaint::query()->create([
            'complaint_number' => 'CMP-000001',
            'customer_id' => $customer1->id,
            'reported_by_user_id' => $custUser1->id,
            'worksite_id' => $worksite1->id,
            'category_id' => $catA->id,
            'service_type_id' => $serviceTypeA->id,
            'priority_id' => $highPriority->id,
            'asset_id' => $asset1->id,
            'title' => 'Alpha Dome Feed Lost',
            'description' => 'Main vault camera offline.',
            'current_status' => ComplaintStatus::Completed,
            'sla_due_at' => $now->copy()->addHours(10),
            'completed_at' => $c1Completed,
            'resolved_at' => $c1Completed,
        ]);
        $complaint1->timestamps = false;
        $complaint1->forceFill(['created_at' => $c1Created])->save();

        ComplaintAssignment::query()->create([
            'complaint_id' => $complaint1->id,
            'technician_id' => $tech1->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => $c1Created->copy()->addMinutes(15),
            'is_active' => true,
        ]);

        $visit1 = ServiceVisit::query()->create([
            'visit_number' => 'VIS-000001',
            'visit_type' => 'complaint',
            'complaint_id' => $complaint1->id,
            'worksite_id' => $worksite1->id,
            'technician_id' => $tech1->id,
            'scheduled_by_user_id' => $techUser1->id,
            'scheduled_start_at' => $c1Created->copy()->addHour(),
            'scheduled_end_at' => $c1Created->copy()->addHours(2),
            'status' => ServiceVisitStatus::Completed,
            'completed_at' => $c1Completed,
        ]);

        // 1 Rejected + 1 Accepted proposal -> 50% accept / 50% reject rate
        ComplaintAppointmentProposal::query()->create([
            'complaint_id' => $complaint1->id,
            'technician_id' => $tech1->id,
            'proposed_by_user_id' => $techUser1->id,
            'attempt_number' => 1,
            'is_admin_intervention' => false,
            'appointment_date' => $now->toDateString(),
            'start_time' => '08:00',
            'end_time' => '09:00',
            'proposed_start_at' => $now->copy()->setTime(8, 0),
            'proposed_end_at' => $now->copy()->setTime(9, 0),
            'estimated_duration_minutes' => 60,
            'work_plan' => 'Inspect and replace faulty camera feed.',
            'status' => AppointmentProposalStatus::Rejected,
            'responded_by_user_id' => $custUser1->id,
            'responded_at' => $now->copy()->subHours(5),
            'rejection_reason' => 'Too early.',
        ]);
        ComplaintAppointmentProposal::query()->create([
            'complaint_id' => $complaint1->id,
            'technician_id' => $tech1->id,
            'proposed_by_user_id' => $techUser1->id,
            'service_visit_id' => $visit1->id,
            'attempt_number' => 2,
            'is_admin_intervention' => false,
            'appointment_date' => $now->toDateString(),
            'start_time' => '10:00',
            'end_time' => '11:00',
            'proposed_start_at' => $now->copy()->setTime(10, 0),
            'proposed_end_at' => $now->copy()->setTime(11, 0),
            'estimated_duration_minutes' => 60,
            'work_plan' => 'Inspect and replace faulty camera feed.',
            'status' => AppointmentProposalStatus::Accepted,
            'responded_by_user_id' => $custUser1->id,
            'responded_at' => $now->copy()->subHours(4),
        ]);

        ComplaintFeedback::query()->create([
            'complaint_id' => $complaint1->id,
            'customer_id' => $customer1->id,
            'rating' => 5,
            'technician_rating' => 5,
            'submitted_at' => $now->copy()->subHour(),
        ]);

        // Complaint 2: Repeated / Reopened + SLA Breached + Active Scheduled visit on tech1 & asset1
        $complaint2 = Complaint::query()->create([
            'complaint_number' => 'CMP-000002',
            'customer_id' => $customer1->id,
            'reported_by_user_id' => $custUser1->id,
            'worksite_id' => $worksite1->id,
            'category_id' => $catA->id,
            'service_type_id' => $serviceTypeA->id,
            'priority_id' => $highPriority->id,
            'asset_id' => $asset1->id,
            'title' => 'Alpha Dome Flicker Return',
            'description' => 'Intermittent IR cut failure.',
            'current_status' => ComplaintStatus::Reopened,
            'reopened_at' => $now->copy()->subHours(1),
            'sla_due_at' => $now->copy()->subHours(3),
        ]);
        $complaint2->timestamps = false;
        $complaint2->forceFill(['created_at' => $now->copy()->subDays(2)])->save();

        ComplaintAssignment::query()->create([
            'complaint_id' => $complaint2->id,
            'technician_id' => $tech1->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => $now->copy()->subDays(1),
            'is_active' => true,
        ]);

        ServiceVisit::query()->create([
            'visit_number' => 'VIS-000002',
            'visit_type' => 'complaint',
            'complaint_id' => $complaint2->id,
            'worksite_id' => $worksite1->id,
            'technician_id' => $tech1->id,
            'scheduled_by_user_id' => $techUser1->id,
            'scheduled_start_at' => $now->copy()->addDay(),
            'scheduled_end_at' => $now->copy()->addDay()->addHour(),
            'status' => ServiceVisitStatus::Scheduled,
        ]);

        // Complaint 3: Pending complaint for Customer 2 in District B / Town B / Cat B / Normal
        $complaint3 = Complaint::query()->create([
            'complaint_number' => 'CMP-000003',
            'customer_id' => $customer2->id,
            'reported_by_user_id' => $custUser2->id,
            'worksite_id' => $worksite2->id,
            'category_id' => $catB->id,
            'service_type_id' => $serviceTypeB->id,
            'priority_id' => $normalPriority->id,
            'title' => 'Beta Router Packet Loss',
            'description' => 'High latency on WAN.',
            'current_status' => ComplaintStatus::Submitted,
            'sla_due_at' => $now->copy()->addHours(24),
        ]);
        $complaint3->timestamps = false;
        $complaint3->forceFill(['created_at' => $now->copy()->subDays(10)])->save();

        // Preventive Maintenance Visits: 1 completed + 1 scheduled -> 50% PM rate
        ServiceVisit::query()->create([
            'visit_number' => 'PM-000001',
            'visit_type' => 'preventive_maintenance',
            'worksite_id' => $worksite1->id,
            'technician_id' => $tech1->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => $now->copy()->subDays(1),
            'scheduled_end_at' => $now->copy()->subDays(1)->addHours(2),
            'status' => ServiceVisitStatus::Completed,
            'completed_at' => $now->copy()->subDays(1)->addHours(2),
        ]);
        ServiceVisit::query()->create([
            'visit_number' => 'PM-000002',
            'visit_type' => 'preventive_maintenance',
            'worksite_id' => $worksite2->id,
            'technician_id' => $tech1->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => $now->copy()->addDays(2),
            'scheduled_end_at' => $now->copy()->addDays(2)->addHours(2),
            'status' => ServiceVisitStatus::Scheduled,
        ]);

        // 1. Verify Service calculations directly
        $service = app(AdminAnalyticsService::class);
        $summary = $service->getBusinessSummary();
        $this->assertSame(3, $summary['total_complaints']);
        $this->assertSame(1, $summary['completed_complaints']);
        $this->assertSame(2, $summary['pending_complaints']); // Submitted + Reopened both belong to pendingStatuses()
        $this->assertSame(1, $summary['repeated_complaints']);
        $this->assertSame(1, $summary['sla_breaches']);
        $this->assertEquals(4.0, $summary['avg_resolution_hours']);
        $this->assertSame(2, $summary['preventive_maintenance']['total']);
        $this->assertSame(1, $summary['preventive_maintenance']['completed']);
        $this->assertEquals(50.0, $summary['preventive_maintenance']['completion_rate']);

        $customerStats = $service->getCustomerAnalytics()->getCollection()->keyBy('customer_code');
        $this->assertSame(2, (int) $customerStats['CUS-000001']->total_complaints);
        $this->assertSame(1, (int) $customerStats['CUS-000001']->completed_complaints);
        $this->assertSame(1, (int) $customerStats['CUS-000001']->repeated_complaints);
        $this->assertSame(1, (int) $customerStats['CUS-000002']->total_complaints);
        $this->assertSame(1, (int) $customerStats['CUS-000002']->pending_complaints);

        $equipmentStats = $service->getEquipmentFailureHistory()->getCollection()->keyBy('asset_tag');
        $this->assertSame(2, (int) $equipmentStats['CAM-ALPHA-01']->failure_count);

        $techStats = $service->getTechnicianAnalytics()->getCollection()->keyBy('employee_code');
        $kasun = $techStats['TECH-0001'];
        $this->assertSame(2, $kasun['total_assigned_jobs']);
        $this->assertSame(2, $kasun['completed_jobs']); // 1 complaint visit + 1 PM visit
        $this->assertSame(1, $kasun['pending_jobs']); // CMP-000002 active not completed
        $this->assertSame(2, $kasun['active_workload_visits']); // VIS-000002 + PM-000002
        $this->assertEquals(4.0, $kasun['avg_resolution_hours']);
        $this->assertEquals(50.0, $kasun['acceptance_rate']);
        $this->assertEquals(50.0, $kasun['rejection_rate']);
        $this->assertEquals(5.0, $kasun['avg_rating']);

        // 2. Verify Web Analytics Page + Multi-Filter narrowing
        $this->actingAs($admin)
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->assertSee('Alpha Holdings')
            ->assertSee('Kasun Perera')
            ->assertSee('CAM-ALPHA-01')
            ->assertSee('CMP-000001')
            ->assertSee('CMP-000003');

        $this->actingAs($admin)
            ->get(route('admin.analytics.index', [
                'date_from' => $now->copy()->subDays(3)->toDateString(),
                'date_to' => $now->toDateString(),
                'customer_id' => $customer1->id,
                'technician_id' => $tech1->id,
                'district_id' => $districtA->id,
                'town_id' => $townA->id,
                'category_id' => $catA->id,
                'priority_id' => $highPriority->id,
                'status' => ComplaintStatus::Completed->value,
            ]))
            ->assertOk()
            ->assertSee('CMP-000001')
            ->assertDontSee('CMP-000002')
            ->assertDontSee('CMP-000003');

        // 3. Verify API v1 Analytics Endpoint
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/analytics?customer_id='.$customer1->id)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.total_complaints', 2)
            ->assertJsonPath('data.summary.repeated_complaints', 1);

        // 4. Verify PDF Export
        $pdfResponse = $this->actingAs($admin)->get(route('admin.analytics.export.pdf', [
            'customer_id' => $customer1->id,
        ]));
        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        // 5. Verify Real Multi-Sheet XLSX Export (readable by OpenSpout)
        $xlsxResponse = $this->actingAs($admin)->get(route('admin.analytics.export.excel', [
            'district_id' => $districtA->id,
        ]));
        $xlsxResponse->assertOk();
        $xlsxResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $xlsxPath = $xlsxResponse->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($xlsxPath);

        $sheetNames = [];
        $complaintNumbersInSheet = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheetNames[] = $sheet->getName();
            if ($sheet->getName() === 'Complaint Records') {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = $row->toArray();
                    if (isset($cells[0]) && str_starts_with((string) $cells[0], 'CMP-')) {
                        $complaintNumbersInSheet[] = $cells[0];
                    }
                }
            }
        }
        $reader->close();
        @unlink($xlsxPath);

        $this->assertSame([
            'Business Summary',
            'Customer Analytics',
            'Technician Analytics',
            'Complaint Records',
        ], $sheetNames);
        $this->assertEqualsCanonicalizing(['CMP-000001', 'CMP-000002'], $complaintNumbersInSheet);
    }
}
