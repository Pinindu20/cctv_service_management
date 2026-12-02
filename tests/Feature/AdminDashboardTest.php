<?php

namespace Tests\Feature;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Enums\UserRole;
use App\Livewire\Admin\DashboardOverview;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianAvailability;
use App\Models\TechnicianLeave;
use App\Models\TechnicianPosition;
use App\Models\User;
use App\Services\AdminDashboardService;
use Database\Seeders\ComplaintLookupSeeder;
use Database\Seeders\GeoLocationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TechnicianPositionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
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

    public function test_non_admin_cannot_access_admin_dashboard_or_modules(): void
    {
        $customer = User::factory()->withRole(UserRole::Customer)->create();

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($customer)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.module', 'complaints'))->assertForbidden();
    }

    public function test_admin_sidebar_renders_all_fifteen_navigation_items_and_module_routes(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk();

        $sidebarItems = [
            'Dashboard',
            'Customers',
            'Worksites',
            'Technicians',
            'Complaints',
            'Appointments',
            'Live Tracking',
            'Service Categories',
            'Technician Positions',
            'Districts &amp; Towns',
            'Equipment &amp; Assets',
            'Maintenance Reports',
            'Analytics',
            'Notifications',
            'Settings',
        ];

        foreach ($sidebarItems as $label) {
            $response->assertSee($label, false);
        }

        foreach (['worksites', 'complaints', 'appointments', 'live-tracking', 'service-categories', 'technician-positions', 'districts-towns', 'equipment-assets', 'maintenance-reports', 'analytics', 'notifications', 'settings'] as $module) {
            $this->actingAs($admin)->get(route('admin.module', $module))->assertOk();
        }
    }

    public function test_admin_dashboard_computes_real_database_statistics_charts_and_sections(): void
    {
        $admin = User::factory()->withRole(UserRole::Admin)->create();
        $district = District::query()->firstOrFail();
        $town = $district->towns()->firstOrFail();
        $position = TechnicianPosition::query()->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $serviceType = ComplaintServiceType::query()->where('category_id', $category->id)->firstOrFail();
        $priority = ComplaintPriority::query()->firstOrFail();

        // Create Customer + 2 Worksites
        $customerUser = User::factory()->withRole(UserRole::Customer)->create(['name' => 'Apex Retail']);
        $customer = Customer::query()->create([
            'user_id' => $customerUser->id,
            'customer_code' => 'CUS-000001',
            'customer_type' => 'business',
        ]);
        $site1 = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000001',
            'site_name' => 'Main Branch',
            'address_line_1' => '10 Galle Rd',
            'is_primary' => true,
        ]);
        $site2 = CustomerWorksite::query()->create([
            'customer_id' => $customer->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'site_code' => 'SITE-000002',
            'site_name' => 'Warehouse',
            'address_line_1' => '20 Kandy Rd',
            'is_primary' => false,
        ]);

        // Create 1 Approved Available Tech + 1 Pending Tech
        $techUser1 = User::factory()->withRole(UserRole::Technician)->create(['name' => 'Saman Tech']);
        $tech1 = Technician::query()->create([
            'user_id' => $techUser1->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000001',
            'nic' => '199012345678',
            'address' => 'Colombo',
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_by_user_id' => $admin->id,
            'approved_at' => now(),
            'duty_status' => TechnicianDutyStatus::Available,
        ]);

        TechnicianAvailability::query()->create([
            'technician_id' => $tech1->id,
            'day_of_week' => now(config('app.timezone'))->dayOfWeek,
            'start_time' => '08:30:00',
            'end_time' => '17:30:00',
            'is_working_day' => true,
        ]);

        TechnicianLeave::query()->create([
            'technician_id' => $tech1->id,
            'leave_type' => 'casual',
            'start_date' => now(config('app.timezone'))->toDateString(),
            'end_date' => now(config('app.timezone'))->toDateString(),
            'status' => 'approved',
        ]);

        $techUser2 = User::factory()->withRole(UserRole::Technician)->create(['name' => 'Pending Tech']);
        $tech2 = Technician::query()->create([
            'user_id' => $techUser2->id,
            'position_id' => $position->id,
            'district_id' => $district->id,
            'town_id' => $town->id,
            'employee_code' => 'TECH-000002',
            'nic' => '199512345678',
            'address' => 'Gampaha',
            'approval_status' => TechnicianApprovalStatus::Pending,
            'duty_status' => TechnicianDutyStatus::OffDuty,
        ]);

        // Create Complaints across statuses
        $pendingComplaint = Complaint::query()->create([
            'complaint_number' => 'CMP-2026-000001',
            'customer_id' => $customer->id,
            'worksite_id' => $site1->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'reported_by_user_id' => $customerUser->id,
            'title' => 'Camera 01 Offline',
            'description' => 'No video feed on channel 1.',
            'current_status' => ComplaintStatus::Submitted,
        ]);

        $assignedComplaint = Complaint::query()->create([
            'complaint_number' => 'CMP-2026-000002',
            'customer_id' => $customer->id,
            'worksite_id' => $site2->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'reported_by_user_id' => $customerUser->id,
            'title' => 'NVR Beeping',
            'description' => 'Disk error alert.',
            'current_status' => ComplaintStatus::Assigned,
        ]);

        $cancelledComplaint = Complaint::query()->create([
            'complaint_number' => 'CMP-2026-000003',
            'customer_id' => $customer->id,
            'worksite_id' => $site1->id,
            'category_id' => $category->id,
            'service_type_id' => $serviceType->id,
            'priority_id' => $priority->id,
            'reported_by_user_id' => $customerUser->id,
            'title' => 'Duplicate Ticket',
            'description' => 'Cancelled by user.',
            'current_status' => ComplaintStatus::Cancelled,
            'cancelled_at' => now(),
        ]);

        // Create Visits (1 Scheduled, 1 In Progress, 1 Completed + Report)
        ServiceVisit::query()->create([
            'visit_number' => 'VST-2026-000001',
            'visit_type' => 'complaint',
            'complaint_id' => $assignedComplaint->id,
            'worksite_id' => $site2->id,
            'technician_id' => $tech1->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now()->addHours(4),
            'scheduled_end_at' => now()->addHours(5),
            'status' => ServiceVisitStatus::Scheduled,
        ]);

        ServiceVisit::query()->create([
            'visit_number' => 'VST-2026-000002',
            'visit_type' => 'complaint',
            'complaint_id' => $pendingComplaint->id,
            'worksite_id' => $site1->id,
            'technician_id' => $tech1->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now()->subHour(),
            'scheduled_end_at' => now()->addHour(),
            'status' => ServiceVisitStatus::InProgress,
            'started_at' => now()->subMinutes(30),
        ]);

        $completedVisit = ServiceVisit::query()->create([
            'visit_number' => 'VST-2026-000003',
            'visit_type' => 'complaint',
            'complaint_id' => $assignedComplaint->id,
            'worksite_id' => $site2->id,
            'technician_id' => $tech1->id,
            'scheduled_by_user_id' => $admin->id,
            'scheduled_start_at' => now()->subDays(1),
            'scheduled_end_at' => now()->subDays(1)->addHour(),
            'status' => ServiceVisitStatus::Completed,
            'completed_at' => now()->subDays(1)->addHour(),
        ]);

        ServiceReport::query()->create([
            'report_number' => 'SR-2026-000001',
            'service_visit_id' => $completedVisit->id,
            'technician_id' => $tech1->id,
            'technician_name_snapshot' => $techUser1->name,
            'work_performed' => 'Replaced faulty 12V PSU.',
            'resolution_outcome' => 'resolved',
            'submitted_at' => now()->subDays(1)->addHour(),
        ]);

        $service = app(AdminDashboardService::class);
        $stats = $service->getStatistics();

        $this->assertSame(1, $stats['total_customers']);
        $this->assertSame(2, $stats['total_technicians']);
        $this->assertSame(1, $stats['approved_technicians']);
        $this->assertSame(1, $stats['pending_technician_approvals']);
        $this->assertSame(2, $stats['total_worksites']);
        $this->assertSame(3, $stats['total_complaints']);
        $this->assertSame(1, $stats['pending_complaints']);
        $this->assertSame(1, $stats['assigned_complaints']);
        $this->assertSame(1, $stats['scheduled_appointments']);
        $this->assertSame(1, $stats['in_progress_jobs']);
        $this->assertSame(1, $stats['completed_jobs']);
        $this->assertSame(1, $stats['cancelled_complaints']);

        $charts = $service->getChartData(6);
        $this->assertCount(6, $charts['monthly_complaint_trends']['labels']);
        $this->assertSame(3, array_sum($charts['monthly_complaint_trends']['total']));
        $this->assertSame([$district->name], $charts['district_wise_complaints']['labels']);
        $this->assertSame([3], $charts['district_wise_complaints']['values']);
        $this->assertSame(['Saman Tech'], $charts['technician_performance']['labels']);
        $this->assertSame([1], $charts['technician_performance']['completed_jobs']);
        $this->assertSame([1], $charts['technician_performance']['reports_submitted']);
        $this->assertSame(1, end($charts['customer_growth']['cumulative_customers']));

        $sections = $service->getSections();
        $this->assertSame(1, $sections['technician_availability']['on_leave_today']);
        $this->assertSame(1, $sections['technician_availability']['scheduled_on_shift_today']);
        $this->assertSame(1, $sections['technician_availability']['duty_counts']['available']);

        // Verify Livewire component rendering, chart timeframe change, and inline technician approval
        $this->actingAs($admin);

        Livewire::test(DashboardOverview::class)
            ->assertSee('CMP-2026-000001')
            ->assertSee('Apex Retail')
            ->assertSee('Pending Tech')
            ->assertSee('VST-2026-000001')
            ->assertSee('VST-2026-000002')
            ->call('setChartMonths', 12)
            ->assertDispatched('admin-charts-updated')
            ->call('approveTechnician', $tech2->id)
            ->assertDispatched('admin-charts-updated');

        $this->assertSame(TechnicianApprovalStatus::Approved, $tech2->fresh()->approval_status);
    }
}
