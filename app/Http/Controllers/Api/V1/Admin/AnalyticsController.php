<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Services\AdminAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly AdminAnalyticsService $analyticsService,
    ) {}

    public function summary(Request $request): JsonResponse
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

        $filters = array_filter($validated, fn (mixed $v): bool => $v !== null && $v !== '');

        return response()->json([
            'success' => true,
            'message' => 'Admin analytics summary retrieved successfully.',
            'data' => [
                'filters' => $filters,
                'summary' => $this->analyticsService->getBusinessSummary($filters),
                'charts' => $this->analyticsService->getAnalyticsCharts($filters),
                'technician_monthly' => $this->analyticsService->getTechnicianMonthlyPerformance($filters),
                'customers' => $this->analyticsService->getCustomerAnalytics($filters, 15),
                'technicians' => $this->analyticsService->getTechnicianAnalytics($filters, 15),
                'worksites' => $this->analyticsService->getWorksiteComplaintHistory($filters, 15),
                'equipment_failures' => $this->analyticsService->getEquipmentFailureHistory($filters, 15),
            ],
        ]);
    }
}
