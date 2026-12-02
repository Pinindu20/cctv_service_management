<?php

namespace App\Services;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianAvailability;
use App\Models\TechnicianLeave;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    public function getStatistics(): array
    {
        $complaintStatusCounts = Complaint::query()
            ->select('current_status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('current_status')
            ->pluck('aggregate', 'current_status');

        $visitStatusCounts = ServiceVisit::query()
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $pendingComplaints = collect(ComplaintStatus::pendingStatuses())
            ->sum(fn (string $status): int => (int) ($complaintStatusCounts[$status] ?? 0));

        $assignedComplaints = collect(ComplaintStatus::assignedStatuses())
            ->sum(fn (string $status): int => (int) ($complaintStatusCounts[$status] ?? 0));

        $inProgressJobs = collect(ServiceVisitStatus::activeJobStatuses())
            ->sum(fn (string $status): int => (int) ($visitStatusCounts[$status] ?? 0));

        return [
            'total_customers' => Customer::query()->count(),
            'total_technicians' => Technician::query()->count(),
            'approved_technicians' => Technician::query()
                ->where('approval_status', TechnicianApprovalStatus::Approved->value)
                ->count(),
            'pending_technician_approvals' => Technician::query()
                ->where('approval_status', TechnicianApprovalStatus::Pending->value)
                ->count(),
            'total_worksites' => CustomerWorksite::query()->count(),
            'total_complaints' => (int) $complaintStatusCounts->sum(),
            'pending_complaints' => $pendingComplaints,
            'assigned_complaints' => $assignedComplaints,
            'scheduled_appointments' => (int) ($visitStatusCounts[ServiceVisitStatus::Scheduled->value] ?? 0),
            'in_progress_jobs' => $inProgressJobs,
            'completed_jobs' => (int) ($visitStatusCounts[ServiceVisitStatus::Completed->value] ?? 0),
            'cancelled_complaints' => (int) ($complaintStatusCounts[ComplaintStatus::Cancelled->value] ?? 0),
        ];
    }

    public function getChartData(int $months = 6): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $months = in_array($months, [3, 6, 12], true) ? $months : 6;

        $startLocal = Carbon::now($tz)->startOfMonth()->subMonths($months - 1);
        $endLocal = Carbon::now($tz)->endOfMonth();
        $period = CarbonPeriod::create($startLocal, '1 month', $endLocal->copy()->startOfMonth());

        $monthKeys = [];
        $monthLabels = [];
        foreach ($period as $dt) {
            $monthKeys[] = $dt->format('Y-m');
            $monthLabels[] = $dt->format('M Y');
        }

        return [
            'monthly_complaint_trends' => $this->buildMonthlyComplaintTrends($monthKeys, $monthLabels, $startLocal, $tz),
            'complaints_by_status' => $this->buildComplaintsByStatus(),
            'complaints_by_category' => $this->buildComplaintsByCategory(),
            'district_wise_complaints' => $this->buildDistrictWiseComplaints(),
            'technician_performance' => $this->buildTechnicianPerformance(),
            'customer_growth' => $this->buildCustomerGrowth($monthKeys, $monthLabels, $startLocal, $tz),
        ];
    }

    public function getSections(): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $todayLocal = Carbon::now($tz)->toDateString();
        $todayWeekday = Carbon::now($tz)->dayOfWeek;

        $dutyCountsRaw = Technician::query()
            ->where('approval_status', TechnicianApprovalStatus::Approved->value)
            ->select('duty_status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('duty_status')
            ->pluck('aggregate', 'duty_status');

        $dutyCounts = [
            'available' => (int) ($dutyCountsRaw[TechnicianDutyStatus::Available->value] ?? 0),
            'busy' => (int) ($dutyCountsRaw[TechnicianDutyStatus::Busy->value] ?? 0),
            'on_break' => (int) ($dutyCountsRaw[TechnicianDutyStatus::OnBreak->value] ?? 0),
            'off_duty' => (int) ($dutyCountsRaw[TechnicianDutyStatus::OffDuty->value] ?? 0),
        ];

        $onLeaveToday = TechnicianLeave::query()
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $todayLocal)
            ->whereDate('end_date', '>=', $todayLocal)
            ->distinct('technician_id')
            ->count('technician_id');

        $scheduledOnShiftToday = TechnicianAvailability::query()
            ->where('day_of_week', $todayWeekday)
            ->where('is_working_day', true)
            ->whereHas('technician', fn ($q) => $q->where('approval_status', TechnicianApprovalStatus::Approved->value))
            ->count();

        return [
            'recent_complaints' => Complaint::query()
                ->with(['customer.user', 'worksite', 'category', 'priority'])
                ->latest()
                ->limit(5)
                ->get(),

            'recent_customers' => Customer::query()
                ->with('user')
                ->withCount('worksites')
                ->latest()
                ->limit(5)
                ->get(),

            'pending_technicians' => Technician::query()
                ->with(['user', 'position', 'district', 'town'])
                ->where('approval_status', TechnicianApprovalStatus::Pending->value)
                ->latest()
                ->limit(5)
                ->get(),

            'upcoming_appointments' => ServiceVisit::query()
                ->with(['worksite.customer.user', 'technician.user', 'complaint'])
                ->where('status', ServiceVisitStatus::Scheduled->value)
                ->where('scheduled_start_at', '>=', now())
                ->orderBy('scheduled_start_at')
                ->limit(5)
                ->get(),

            'active_maintenance_jobs' => ServiceVisit::query()
                ->with(['worksite.customer.user', 'technician.user', 'complaint'])
                ->whereIn('status', ServiceVisitStatus::activeJobStatuses())
                ->orderByDesc('started_at')
                ->orderByDesc('arrived_at')
                ->limit(5)
                ->get(),

            'technician_availability' => [
                'duty_counts' => $dutyCounts,
                'on_leave_today' => $onLeaveToday,
                'scheduled_on_shift_today' => $scheduledOnShiftToday,
                'available_technicians' => Technician::query()
                    ->with(['user', 'position', 'district'])
                    ->where('approval_status', TechnicianApprovalStatus::Approved->value)
                    ->where('duty_status', TechnicianDutyStatus::Available->value)
                    ->where('is_available_for_dispatch', true)
                    ->limit(5)
                    ->get(),
            ],
        ];
    }

    private function buildMonthlyComplaintTrends(array $monthKeys, array $monthLabels, Carbon $startLocal, string $tz): array
    {
        $createdBuckets = array_fill_keys($monthKeys, 0);
        $resolvedBuckets = array_fill_keys($monthKeys, 0);

        $complaints = Complaint::query()
            ->where('created_at', '>=', $startLocal->copy()->utc())
            ->get(['created_at', 'resolved_at', 'current_status']);

        foreach ($complaints as $complaint) {
            $createdMonth = $complaint->created_at?->copy()->timezone($tz)->format('Y-m');
            if ($createdMonth && array_key_exists($createdMonth, $createdBuckets)) {
                $createdBuckets[$createdMonth]++;
            }

            if ($complaint->resolved_at) {
                $resolvedMonth = $complaint->resolved_at->copy()->timezone($tz)->format('Y-m');
                if (array_key_exists($resolvedMonth, $resolvedBuckets)) {
                    $resolvedBuckets[$resolvedMonth]++;
                }
            }
        }

        return [
            'labels' => $monthLabels,
            'total' => array_values($createdBuckets),
            'resolved' => array_values($resolvedBuckets),
        ];
    }

    private function buildComplaintsByStatus(): array
    {
        $counts = Complaint::query()
            ->select('current_status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('current_status')
            ->pluck('aggregate', 'current_status');

        $labels = [];
        $values = [];

        foreach (ComplaintStatus::cases() as $status) {
            $count = (int) ($counts[$status->value] ?? 0);
            if ($count > 0 || $counts->isEmpty()) {
                $labels[] = $status->label();
                $values[] = $count;
            }
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    private function buildComplaintsByCategory(): array
    {
        $rows = DB::table('complaint_categories as cc')
            ->leftJoin('complaints as c', function ($join): void {
                $join->on('c.category_id', '=', 'cc.id')
                    ->whereNull('c.deleted_at');
            })
            ->where('cc.is_active', true)
            ->select('cc.name', DB::raw('COUNT(c.id) as aggregate'))
            ->groupBy('cc.id', 'cc.name', 'cc.sort_order')
            ->orderBy('cc.sort_order')
            ->get();

        return [
            'labels' => $rows->pluck('name')->all(),
            'values' => $rows->pluck('aggregate')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    private function buildDistrictWiseComplaints(): array
    {
        $rows = DB::table('complaints as c')
            ->join('customer_worksites as cw', 'cw.id', '=', 'c.worksite_id')
            ->join('districts as d', 'd.id', '=', 'cw.district_id')
            ->whereNull('c.deleted_at')
            ->select('d.name', DB::raw('COUNT(c.id) as aggregate'))
            ->groupBy('d.id', 'd.name')
            ->orderByDesc('aggregate')
            ->limit(8)
            ->get();

        return [
            'labels' => $rows->pluck('name')->all(),
            'values' => $rows->pluck('aggregate')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    private function buildTechnicianPerformance(): array
    {
        $rows = Technician::query()
            ->with('user:id,name')
            ->where('approval_status', TechnicianApprovalStatus::Approved->value)
            ->withCount([
                'serviceVisits as completed_jobs_count' => fn ($q) => $q->where('status', ServiceVisitStatus::Completed->value),
                'serviceReports as reports_count',
            ])
            ->orderByDesc('completed_jobs_count')
            ->limit(7)
            ->get();

        return [
            'labels' => $rows->map(fn (Technician $t) => $t->user?->name ?? $t->employee_code)->all(),
            'completed_jobs' => $rows->pluck('completed_jobs_count')->map(fn ($v) => (int) $v)->all(),
            'reports_submitted' => $rows->pluck('reports_count')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    private function buildCustomerGrowth(array $monthKeys, array $monthLabels, Carbon $startLocal, string $tz): array
    {
        $monthlyNew = array_fill_keys($monthKeys, 0);

        $baselineCount = Customer::query()
            ->where('created_at', '<', $startLocal->copy()->utc())
            ->count();

        $customers = Customer::query()
            ->where('created_at', '>=', $startLocal->copy()->utc())
            ->get(['created_at']);

        foreach ($customers as $customer) {
            $month = $customer->created_at?->copy()->timezone($tz)->format('Y-m');
            if ($month && array_key_exists($month, $monthlyNew)) {
                $monthlyNew[$month]++;
            }
        }

        $cumulative = [];
        $running = $baselineCount;
        foreach ($monthlyNew as $count) {
            $running += $count;
            $cumulative[] = $running;
        }

        return [
            'labels' => $monthLabels,
            'new_customers' => array_values($monthlyNew),
            'cumulative_customers' => $cumulative,
        ];
    }
}
