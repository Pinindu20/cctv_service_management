<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\Customer;
use App\Models\District;
use App\Models\Technician;
use App\Models\Town;
use App\Services\AdminAnalyticsService;
use App\Services\AnalyticsExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly AdminAnalyticsService $analyticsService,
        private readonly AnalyticsExportService $exportService,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);

        return view('admin.analytics.index', [
            'filters' => $filters,
            'summary' => $this->analyticsService->getBusinessSummary($filters),
            'charts' => $this->analyticsService->getAnalyticsCharts($filters),
            'technicianMonthly' => $this->analyticsService->getTechnicianMonthlyPerformance($filters),
            'customersAnalytics' => $this->analyticsService->getCustomerAnalytics($filters, 10),
            'worksitesHistory' => $this->analyticsService->getWorksiteComplaintHistory($filters, 10),
            'equipmentHistory' => $this->analyticsService->getEquipmentFailureHistory($filters, 10),
            'technicianAnalytics' => $this->analyticsService->getTechnicianAnalytics($filters, 10),
            'filteredComplaints' => $this->analyticsService->getFilteredComplaintsPaginated($filters, 15),
            'filterOptions' => [
                'customers' => Customer::query()->with('user:id,name')->orderBy('customer_code')->get(['id', 'user_id', 'customer_code']),
                'technicians' => Technician::query()->approved()->with('user:id,name')->orderBy('employee_code')->get(['id', 'user_id', 'employee_code']),
                'districts' => District::query()->orderBy('name')->get(['id', 'name']),
                'towns' => Town::query()->orderBy('name')->get(['id', 'district_id', 'name']),
                'categories' => ComplaintCategory::query()->orderBy('name')->get(['id', 'name']),
                'priorities' => ComplaintPriority::query()->orderBy('severity_rank')->get(['id', 'name']),
                'statuses' => ComplaintStatus::cases(),
            ],
        ]);
    }

    public function exportPdf(Request $request): Response
    {
        return $this->exportService->exportPdf($this->validatedFilters($request));
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        return $this->exportService->exportExcel($this->validatedFilters($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'technician_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'town_id' => ['nullable', 'integer', 'exists:towns,id'],
            'category_id' => ['nullable', 'integer', 'exists:complaint_categories,id'],
            'priority_id' => ['nullable', 'integer', 'exists:complaint_priorities,id'],
            'status' => ['nullable', 'string', Rule::in(array_map(fn (ComplaintStatus $s): string => $s->value, ComplaintStatus::cases()))],
        ]);

        return array_filter($validated, fn (mixed $v): bool => $v !== null && $v !== '');
    }
}
