<?php

namespace App\Services;

use App\Enums\AppointmentProposalStatus;
use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\CustomerWorksite;
use App\Models\ServiceVisit;
use App\Models\Technician;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminAnalyticsService
{
    /**
     * Build the base filtered Complaint query without eager-loading heavy payloads.
     *
     * @param  array<string, mixed>  $filters
     */
    public function filteredComplaintsQuery(array $filters = []): Builder
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return Complaint::query()
            ->when(! empty($filters['date_from']), function (Builder $q) use ($filters, $tz): void {
                $from = Carbon::parse((string) $filters['date_from'], $tz)->startOfDay();
                $q->where('complaints.created_at', '>=', $from);
            })
            ->when(! empty($filters['date_to']), function (Builder $q) use ($filters, $tz): void {
                $to = Carbon::parse((string) $filters['date_to'], $tz)->endOfDay();
                $q->where('complaints.created_at', '<=', $to);
            })
            ->when(! empty($filters['customer_id']), fn (Builder $q) => $q->where('complaints.customer_id', $filters['customer_id']))
            ->when(! empty($filters['category_id']), fn (Builder $q) => $q->where('complaints.category_id', $filters['category_id']))
            ->when(! empty($filters['priority_id']), fn (Builder $q) => $q->where('complaints.priority_id', $filters['priority_id']))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('complaints.current_status', $filters['status']))
            ->when(! empty($filters['district_id']), function (Builder $q) use ($filters): void {
                $q->whereHas('worksite', fn (Builder $wq) => $wq->where('district_id', $filters['district_id']));
            })
            ->when(! empty($filters['town_id']), function (Builder $q) use ($filters): void {
                $q->whereHas('worksite', fn (Builder $wq) => $wq->where('town_id', $filters['town_id']));
            })
            ->when(! empty($filters['technician_id']), function (Builder $q) use ($filters): void {
                $q->whereHas('assignments', fn (Builder $aq) => $aq->where('technician_id', $filters['technician_id']));
            });
    }

    /**
     * High-level Business Analytics summary & SLA / Preventive Maintenance KPIs.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getBusinessSummary(array $filters = []): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $nowStr = now($tz)->format('Y-m-d H:i:s');

        $completedValues = $this->completedStatusValues();
        $pendingValues = ComplaintStatus::pendingStatuses();

        $totals = $this->filteredComplaintsQuery($filters)
            ->selectRaw(
                'COUNT(*) as total_complaints,
                 SUM(CASE WHEN current_status IN (?,?,?) THEN 1 ELSE 0 END) as completed_complaints,
                 SUM(CASE WHEN current_status IN (?,?,?,?,?) THEN 1 ELSE 0 END) as pending_complaints,
                 SUM(CASE WHEN reopened_at IS NOT NULL OR current_status = ? THEN 1 ELSE 0 END) as repeated_complaints,
                 SUM(CASE WHEN sla_due_at IS NOT NULL AND sla_due_at < COALESCE(completed_at, resolved_at, ?) AND current_status != ? THEN 1 ELSE 0 END) as sla_breaches',
                array_merge($completedValues, $pendingValues, [
                    ComplaintStatus::Reopened->value,
                    $nowStr,
                    ComplaintStatus::Cancelled->value,
                ])
            )
            ->first();

        $avgResolutionHours = $this->filteredComplaintsQuery($filters)
            ->whereIn('current_status', $completedValues)
            ->whereRaw('COALESCE(completed_at, resolved_at) IS NOT NULL')
            ->selectRaw($this->durationHoursSql('complaints.created_at', 'COALESCE(complaints.completed_at, complaints.resolved_at)').' as avg_hours')
            ->value('avg_hours');

        $pmQuery = ServiceVisit::query()
            ->where('visit_type', 'preventive_maintenance')
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->where('scheduled_start_at', '>=', Carbon::parse((string) $filters['date_from'], $tz)->startOfDay()))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->where('scheduled_start_at', '<=', Carbon::parse((string) $filters['date_to'], $tz)->endOfDay()))
            ->when(! empty($filters['technician_id']), fn (Builder $q) => $q->where('technician_id', $filters['technician_id']))
            ->when(! empty($filters['customer_id']), fn (Builder $q) => $q->whereHas('worksite', fn (Builder $wq) => $wq->where('customer_id', $filters['customer_id'])))
            ->when(! empty($filters['district_id']), fn (Builder $q) => $q->whereHas('worksite', fn (Builder $wq) => $wq->where('district_id', $filters['district_id'])))
            ->when(! empty($filters['town_id']), fn (Builder $q) => $q->whereHas('worksite', fn (Builder $wq) => $wq->where('town_id', $filters['town_id'])));

        $pmTotals = $pmQuery->selectRaw(
            'COUNT(*) as total_pm,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_pm,
             SUM(CASE WHEN status IN (?,?,?,?) THEN 1 ELSE 0 END) as active_pm',
            [
                ServiceVisitStatus::Completed->value,
                ServiceVisitStatus::Scheduled->value,
                ServiceVisitStatus::EnRoute->value,
                ServiceVisitStatus::Arrived->value,
                ServiceVisitStatus::InProgress->value,
            ]
        )->first();

        $pmTotal = (int) ($pmTotals->total_pm ?? 0);
        $pmCompleted = (int) ($pmTotals->completed_pm ?? 0);

        return [
            'total_complaints' => (int) ($totals->total_complaints ?? 0),
            'completed_complaints' => (int) ($totals->completed_complaints ?? 0),
            'pending_complaints' => (int) ($totals->pending_complaints ?? 0),
            'repeated_complaints' => (int) ($totals->repeated_complaints ?? 0),
            'sla_breaches' => (int) ($totals->sla_breaches ?? 0),
            'avg_resolution_hours' => $avgResolutionHours !== null ? round((float) $avgResolutionHours, 1) : 0.0,
            'preventive_maintenance' => [
                'total' => $pmTotal,
                'completed' => $pmCompleted,
                'active' => (int) ($pmTotals->active_pm ?? 0),
                'completion_rate' => $pmTotal > 0 ? round(($pmCompleted / $pmTotal) * 100, 1) : 0.0,
            ],
        ];
    }

    /**
     * All Business & Trend Chart Datasets (Daily, Weekly, Monthly, Category, Priority, District, Town, Customer Registrations).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getAnalyticsCharts(array $filters = []): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $endDate = ! empty($filters['date_to']) ? Carbon::parse((string) $filters['date_to'], $tz)->endOfDay() : now($tz)->endOfDay();

        // 1. Daily complaints (last 14 days up to $endDate)
        $dailyStart = $endDate->copy()->subDays(13)->startOfDay();
        $dailyMap = $this->groupTimestampCounts(
            $this->filteredComplaintsQuery($filters)->where('complaints.created_at', '>=', $dailyStart)->where('complaints.created_at', '<=', $endDate),
            'complaints.created_at',
            'Y-m-d',
            $tz
        );
        $dailyLabels = [];
        $dailyValues = [];
        foreach (CarbonPeriod::create($dailyStart, '1 day', $endDate->copy()->startOfDay()) as $day) {
            $key = $day->format('Y-m-d');
            $dailyLabels[] = $day->format('d M');
            $dailyValues[] = (int) ($dailyMap[$key] ?? 0);
        }

        // 2. Weekly complaints (last 8 weeks)
        $weeklyStart = $endDate->copy()->startOfWeek()->subWeeks(7);
        $weeklyMap = $this->groupTimestampCounts(
            $this->filteredComplaintsQuery($filters)->where('complaints.created_at', '>=', $weeklyStart)->where('complaints.created_at', '<=', $endDate),
            'complaints.created_at',
            'o-W',
            $tz
        );
        $weeklyLabels = [];
        $weeklyValues = [];
        foreach (CarbonPeriod::create($weeklyStart, '1 week', $endDate->copy()->startOfWeek()) as $week) {
            $key = $week->format('o-W');
            $weeklyLabels[] = 'Wk '.$week->format('d M');
            $weeklyValues[] = (int) ($weeklyMap[$key] ?? 0);
        }

        // 3. Monthly complaints (last 6 months)
        $monthlyStart = $endDate->copy()->startOfMonth()->subMonths(5);
        $monthlyMap = $this->groupTimestampCounts(
            $this->filteredComplaintsQuery($filters)->where('complaints.created_at', '>=', $monthlyStart)->where('complaints.created_at', '<=', $endDate),
            'complaints.created_at',
            'Y-m',
            $tz
        );
        $monthlyLabels = [];
        $monthlyValues = [];
        foreach (CarbonPeriod::create($monthlyStart, '1 month', $endDate->copy()->startOfMonth()) as $month) {
            $key = $month->format('Y-m');
            $monthlyLabels[] = $month->format('M Y');
            $monthlyValues[] = (int) ($monthlyMap[$key] ?? 0);
        }

        // 4. Customer registration trends (last 6 months)
        $custRegMap = $this->groupTimestampCounts(
            Customer::query()->where('created_at', '>=', $monthlyStart)->where('created_at', '<=', $endDate),
            'created_at',
            'Y-m',
            $tz
        );
        $custRegValues = [];
        foreach (CarbonPeriod::create($monthlyStart, '1 month', $endDate->copy()->startOfMonth()) as $month) {
            $custRegValues[] = (int) ($custRegMap[$month->format('Y-m')] ?? 0);
        }

        // 5. Category-wise complaints
        $byCategory = $this->filteredComplaintsQuery($filters)
            ->join('complaint_categories', 'complaints.category_id', '=', 'complaint_categories.id')
            ->select('complaint_categories.name', DB::raw('COUNT(*) as total'))
            ->groupBy('complaint_categories.id', 'complaint_categories.name')
            ->orderByDesc('total')
            ->get();

        // 6. Priority-wise complaints
        $byPriority = $this->filteredComplaintsQuery($filters)
            ->join('complaint_priorities', 'complaints.priority_id', '=', 'complaint_priorities.id')
            ->select('complaint_priorities.name', 'complaint_priorities.color_hex', DB::raw('COUNT(*) as total'))
            ->groupBy('complaint_priorities.id', 'complaint_priorities.name', 'complaint_priorities.color_hex', 'complaint_priorities.severity_rank')
            ->orderBy('complaint_priorities.severity_rank')
            ->get();

        // 7. District-wise complaints
        $byDistrict = $this->filteredComplaintsQuery($filters)
            ->join('customer_worksites', 'complaints.worksite_id', '=', 'customer_worksites.id')
            ->join('districts', 'customer_worksites.district_id', '=', 'districts.id')
            ->select('districts.name', DB::raw('COUNT(*) as total'))
            ->groupBy('districts.id', 'districts.name')
            ->orderByDesc('total')
            ->limit(12)
            ->get();

        // 8. Town-wise complaints
        $byTown = $this->filteredComplaintsQuery($filters)
            ->join('customer_worksites', 'complaints.worksite_id', '=', 'customer_worksites.id')
            ->join('towns', 'customer_worksites.town_id', '=', 'towns.id')
            ->join('districts', 'towns.district_id', '=', 'districts.id')
            ->select('towns.name as town_name', 'districts.name as district_name', DB::raw('COUNT(*) as total'))
            ->groupBy('towns.id', 'towns.name', 'districts.name')
            ->orderByDesc('total')
            ->limit(12)
            ->get();

        return [
            'daily' => ['labels' => $dailyLabels, 'values' => $dailyValues],
            'weekly' => ['labels' => $weeklyLabels, 'values' => $weeklyValues],
            'monthly' => ['labels' => $monthlyLabels, 'values' => $monthlyValues],
            'customer_registrations' => ['labels' => $monthlyLabels, 'values' => $custRegValues],
            'by_category' => [
                'labels' => $byCategory->pluck('name')->values()->all(),
                'values' => $byCategory->pluck('total')->map(fn ($v) => (int) $v)->values()->all(),
            ],
            'by_priority' => [
                'labels' => $byPriority->pluck('name')->values()->all(),
                'colors' => $byPriority->pluck('color_hex')->values()->all(),
                'values' => $byPriority->pluck('total')->map(fn ($v) => (int) $v)->values()->all(),
            ],
            'by_district' => [
                'labels' => $byDistrict->pluck('name')->values()->all(),
                'values' => $byDistrict->pluck('total')->map(fn ($v) => (int) $v)->values()->all(),
            ],
            'by_town' => [
                'rows' => $byTown,
                'labels' => $byTown->map(fn ($r) => $r->town_name.' ('.$r->district_name.')')->values()->all(),
                'values' => $byTown->pluck('total')->map(fn ($v) => (int) $v)->values()->all(),
            ],
        ];
    }

    /**
     * Paginated Customer Analytics breakdown via SQL aggregation.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getCustomerAnalytics(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $completed = $this->completedStatusValues();
        $pending = ComplaintStatus::pendingStatuses();

        $filteredSub = $this->filteredComplaintsQuery($filters)->select('complaints.id', 'complaints.customer_id', 'complaints.current_status', 'complaints.reopened_at');

        return Customer::query()
            ->join('users', 'customers.user_id', '=', 'users.id')
            ->leftJoinSub($filteredSub, 'fc', 'fc.customer_id', '=', 'customers.id')
            ->when(! empty($filters['customer_id']), fn (Builder $q) => $q->where('customers.id', $filters['customer_id']))
            ->groupBy('customers.id', 'customers.customer_code', 'users.name', 'users.email', 'customers.created_at')
            ->selectRaw(
                'customers.id,
                 customers.customer_code,
                 users.name as customer_name,
                 users.email as customer_email,
                 customers.created_at as registered_at,
                 COUNT(fc.id) as total_complaints,
                 SUM(CASE WHEN fc.current_status IN (?,?,?) THEN 1 ELSE 0 END) as completed_complaints,
                 SUM(CASE WHEN fc.current_status IN (?,?,?,?,?) THEN 1 ELSE 0 END) as pending_complaints,
                 SUM(CASE WHEN fc.reopened_at IS NOT NULL OR fc.current_status = ? THEN 1 ELSE 0 END) as repeated_complaints',
                array_merge($completed, $pending, [ComplaintStatus::Reopened->value])
            )
            ->orderByDesc('total_complaints')
            ->paginate($perPage, ['*'], 'customers_page')
            ->withQueryString();
    }

    /**
     * Paginated Worksite-wise Complaint History via SQL aggregation.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getWorksiteComplaintHistory(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $completed = $this->completedStatusValues();
        $pending = ComplaintStatus::pendingStatuses();
        $filteredSub = $this->filteredComplaintsQuery($filters)->select('complaints.id', 'complaints.worksite_id', 'complaints.current_status', 'complaints.created_at');

        return CustomerWorksite::query()
            ->join('customers', 'customer_worksites.customer_id', '=', 'customers.id')
            ->join('users', 'customers.user_id', '=', 'users.id')
            ->join('districts', 'customer_worksites.district_id', '=', 'districts.id')
            ->leftJoin('towns', 'customer_worksites.town_id', '=', 'towns.id')
            ->leftJoinSub($filteredSub, 'fc', 'fc.worksite_id', '=', 'customer_worksites.id')
            ->when(! empty($filters['customer_id']), fn (Builder $q) => $q->where('customers.id', $filters['customer_id']))
            ->when(! empty($filters['district_id']), fn (Builder $q) => $q->where('customer_worksites.district_id', $filters['district_id']))
            ->when(! empty($filters['town_id']), fn (Builder $q) => $q->where('customer_worksites.town_id', $filters['town_id']))
            ->groupBy('customer_worksites.id', 'customer_worksites.site_code', 'customer_worksites.site_name', 'users.name', 'districts.name', 'towns.name')
            ->selectRaw(
                'customer_worksites.id,
                 customer_worksites.site_code,
                 customer_worksites.site_name,
                 users.name as customer_name,
                 districts.name as district_name,
                 towns.name as town_name,
                 COUNT(fc.id) as total_complaints,
                 SUM(CASE WHEN fc.current_status IN (?,?,?) THEN 1 ELSE 0 END) as completed_complaints,
                 SUM(CASE WHEN fc.current_status IN (?,?,?,?,?) THEN 1 ELSE 0 END) as pending_complaints,
                 MAX(fc.created_at) as last_complaint_at',
                array_merge($completed, $pending)
            )
            ->orderByDesc('total_complaints')
            ->paginate($perPage, ['*'], 'worksites_page')
            ->withQueryString();
    }

    /**
     * Paginated Equipment Failure History via SQL aggregation.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getEquipmentFailureHistory(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $filteredSub = $this->filteredComplaintsQuery($filters)->whereNotNull('complaints.asset_id')->select('complaints.id', 'complaints.asset_id', 'complaints.created_at');

        return CustomerAsset::query()
            ->join('customer_worksites', 'customer_assets.worksite_id', '=', 'customer_worksites.id')
            ->leftJoinSub($filteredSub, 'fc', 'fc.asset_id', '=', 'customer_assets.id')
            ->when(! empty($filters['customer_id']), fn (Builder $q) => $q->where('customer_worksites.customer_id', $filters['customer_id']))
            ->when(! empty($filters['district_id']), fn (Builder $q) => $q->where('customer_worksites.district_id', $filters['district_id']))
            ->when(! empty($filters['town_id']), fn (Builder $q) => $q->where('customer_worksites.town_id', $filters['town_id']))
            ->groupBy('customer_assets.id', 'customer_assets.asset_tag', 'customer_assets.asset_type', 'customer_assets.brand', 'customer_assets.model', 'customer_worksites.site_name')
            ->selectRaw(
                'customer_assets.id,
                 customer_assets.asset_tag,
                 customer_assets.asset_type,
                 customer_assets.brand,
                 customer_assets.model,
                 customer_worksites.site_name as worksite_name,
                 COUNT(fc.id) as failure_count,
                 MAX(fc.created_at) as last_failure_at'
            )
            ->orderByDesc('failure_count')
            ->paginate($perPage, ['*'], 'assets_page')
            ->withQueryString();
    }

    /**
     * Paginated Technician Analytics & Workload Performance.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getTechnicianAnalytics(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        $paginator = Technician::query()
            ->approved()
            ->with(['user:id,name', 'position:id,name'])
            ->when(! empty($filters['technician_id']), fn (Builder $q) => $q->where('id', $filters['technician_id']))
            ->orderBy('employee_code')
            ->paginate($perPage, ['*'], 'technicians_page')
            ->withQueryString();

        $techIds = $paginator->getCollection()->pluck('id')->all();
        if ($techIds === []) {
            return $paginator;
        }

        // 1. Complaint assignment counts (total assigned & avg resolution hours)
        $complaintIdsSub = $this->filteredComplaintsQuery($filters)->pluck('complaints.id');

        $assignmentStats = DB::table('complaint_assignments')
            ->join('complaints', 'complaint_assignments.complaint_id', '=', 'complaints.id')
            ->whereIn('complaint_assignments.technician_id', $techIds)
            ->when($filters !== [], fn ($q) => $q->whereIn('complaints.id', $complaintIdsSub))
            ->groupBy('complaint_assignments.technician_id')
            ->selectRaw(
                'complaint_assignments.technician_id,
                 COUNT(DISTINCT complaint_assignments.complaint_id) as total_assigned_jobs,
                 SUM(CASE WHEN complaint_assignments.is_active = 1 AND complaints.current_status NOT IN (?,?,?,?) THEN 1 ELSE 0 END) as pending_jobs,
                 AVG(CASE WHEN complaints.current_status IN (?,?,?) AND COALESCE(complaints.completed_at, complaints.resolved_at) IS NOT NULL THEN '.$this->durationHoursSql('complaints.created_at', 'COALESCE(complaints.completed_at, complaints.resolved_at)').' ELSE NULL END) as avg_resolution_hours',
                array_merge(
                    $this->completedStatusValues(),
                    [ComplaintStatus::Cancelled->value],
                    $this->completedStatusValues()
                )
            )
            ->get()
            ->keyBy('technician_id');

        // 2. Service visit completed counts & workload scheduled minutes
        $visitStats = DB::table('service_visits')
            ->whereIn('technician_id', $techIds)
            ->when(! empty($filters['date_from']), fn ($q) => $q->where('scheduled_start_at', '>=', Carbon::parse((string) $filters['date_from'], $tz)->startOfDay()))
            ->when(! empty($filters['date_to']), fn ($q) => $q->where('scheduled_start_at', '<=', Carbon::parse((string) $filters['date_to'], $tz)->endOfDay()))
            ->groupBy('technician_id')
            ->selectRaw(
                'technician_id,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_jobs,
                 SUM(CASE WHEN status IN (?,?,?,?) THEN 1 ELSE 0 END) as active_workload_visits',
                [
                    ServiceVisitStatus::Completed->value,
                    ServiceVisitStatus::Scheduled->value,
                    ServiceVisitStatus::EnRoute->value,
                    ServiceVisitStatus::Arrived->value,
                    ServiceVisitStatus::InProgress->value,
                ]
            )
            ->get()
            ->keyBy('technician_id');

        // 3. Appointment proposal acceptance & rejection rates (non-admin technician proposals)
        $proposalStats = DB::table('complaint_appointment_proposals')
            ->whereIn('technician_id', $techIds)
            ->where('is_admin_intervention', false)
            ->groupBy('technician_id')
            ->selectRaw(
                'technician_id,
                 COUNT(*) as total_proposals,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as accepted_proposals,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected_proposals',
                [
                    AppointmentProposalStatus::Accepted->value,
                    AppointmentProposalStatus::Rejected->value,
                ]
            )
            ->get()
            ->keyBy('technician_id');

        // 4. Customer ratings per technician
        $ratingStats = DB::table('complaint_feedback')
            ->join('complaint_assignments', function ($join): void {
                $join->on('complaint_feedback.complaint_id', '=', 'complaint_assignments.complaint_id')
                    ->where('complaint_assignments.is_active', '=', 1);
            })
            ->whereIn('complaint_assignments.technician_id', $techIds)
            ->groupBy('complaint_assignments.technician_id')
            ->selectRaw('complaint_assignments.technician_id, AVG(COALESCE(complaint_feedback.technician_rating, complaint_feedback.rating)) as avg_rating, COUNT(*) as rating_count')
            ->get()
            ->keyBy('technician_id');

        $paginator->setCollection($paginator->getCollection()->map(function (Technician $tech) use ($assignmentStats, $visitStats, $proposalStats, $ratingStats): array {
            $aStat = $assignmentStats->get($tech->id);
            $vStat = $visitStats->get($tech->id);
            $pStat = $proposalStats->get($tech->id);
            $rStat = $ratingStats->get($tech->id);

            $totalProposals = (int) ($pStat->total_proposals ?? 0);
            $accepted = (int) ($pStat->accepted_proposals ?? 0);
            $rejected = (int) ($pStat->rejected_proposals ?? 0);

            return [
                'id' => $tech->id,
                'employee_code' => $tech->employee_code,
                'name' => $tech->user?->name,
                'position' => $tech->position?->name ?? 'Technician',
                'duty_status' => $tech->duty_status?->label() ?? 'Unknown',
                'total_assigned_jobs' => (int) ($aStat->total_assigned_jobs ?? 0),
                'completed_jobs' => (int) ($vStat->completed_jobs ?? 0),
                'pending_jobs' => (int) ($aStat->pending_jobs ?? 0),
                'active_workload_visits' => (int) ($vStat->active_workload_visits ?? 0),
                'avg_resolution_hours' => isset($aStat->avg_resolution_hours) ? round((float) $aStat->avg_resolution_hours, 1) : 0.0,
                'total_proposals' => $totalProposals,
                'acceptance_rate' => $totalProposals > 0 ? round(($accepted / $totalProposals) * 100, 1) : 0.0,
                'rejection_rate' => $totalProposals > 0 ? round(($rejected / $totalProposals) * 100, 1) : 0.0,
                'avg_rating' => isset($rStat->avg_rating) ? round((float) $rStat->avg_rating, 2) : null,
                'rating_count' => (int) ($rStat->rating_count ?? 0),
            ];
        }));

        return $paginator;
    }

    /**
     * Monthly Technician Completed Performance (top approved technicians across last 6 months).
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    public function getTechnicianMonthlyPerformance(array $filters = []): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $endMonth = ! empty($filters['date_to']) ? Carbon::parse((string) $filters['date_to'], $tz)->startOfMonth() : now($tz)->startOfMonth();
        $startMonth = $endMonth->copy()->subMonths(5);

        $months = [];
        $labels = [];
        foreach (CarbonPeriod::create($startMonth, '1 month', $endMonth) as $m) {
            $months[] = $m->format('Y-m');
            $labels[] = $m->format('M Y');
        }

        $techs = Technician::query()
            ->approved()
            ->with('user:id,name')
            ->when(! empty($filters['technician_id']), fn (Builder $q) => $q->where('id', $filters['technician_id']))
            ->limit(5)
            ->get();

        $datasets = [];
        foreach ($techs as $tech) {
            $completedMap = $this->groupTimestampCounts(
                ServiceVisit::query()
                    ->where('technician_id', $tech->id)
                    ->where('status', ServiceVisitStatus::Completed->value)
                    ->where('completed_at', '>=', $startMonth)
                    ->where('completed_at', '<=', $endMonth->copy()->endOfMonth()),
                'completed_at',
                'Y-m',
                $tz
            );

            $datasets[] = [
                'label' => $tech->user?->name ?? $tech->employee_code,
                'data' => array_map(fn (string $ym): int => (int) ($completedMap[$ym] ?? 0), $months),
            ];
        }

        return ['labels' => $labels, 'datasets' => $datasets];
    }

    /**
     * Paginated Complaint Drilldown list respecting all filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getFilteredComplaintsPaginated(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->filteredComplaintsQuery($filters)
            ->with(['customer.user', 'worksite.district', 'worksite.town', 'category', 'priority', 'activeAssignment.technician.user'])
            ->latest('complaints.created_at')
            ->paginate($perPage, ['*'], 'complaints_page')
            ->withQueryString();
    }

    /**
     * @return list<string>
     */
    private function completedStatusValues(): array
    {
        return [
            ComplaintStatus::Completed->value,
            ComplaintStatus::Resolved->value,
            ComplaintStatus::Closed->value,
        ];
    }

    private function durationHoursSql(string $startCol, string $endCol): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "((julianday({$endCol}) - julianday({$startCol})) * 24.0)";
        }

        return "(TIMESTAMPDIFF(SECOND, {$startCol}, {$endCol}) / 3600.0)";
    }

    /**
     * Fetch only the timestamp column via cursor() so even large tables stay memory-light across MySQL and SQLite.
     *
     * @return array<string, int>
     */
    private function groupTimestampCounts(Builder $query, string $column, string $format, string $tz): array
    {
        $counts = [];

        foreach ($query->toBase()->select($column)->cursor() as $row) {
            $raw = $row->{$column} ?? $row->{basename(str_replace('.', '/', $column))} ?? null;
            if (! $raw) {
                continue;
            }

            $key = Carbon::parse((string) $raw, $tz)->format($format);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }
}
