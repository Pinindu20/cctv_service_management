<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\CustomerAsset;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\Expense;
use App\Models\Material;
use App\Models\TechnicianPosition;
use App\Services\CompanyDetailService;
use App\Services\GeoLocationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    use ApiResponse;

    public function districts(): JsonResponse
    {
        $districts = District::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return $this->successResponse($districts);
    }

    public function townsByDistrict(District $district): JsonResponse
    {
        $towns = $district->towns()
            ->active()
            ->orderBy('name')
            ->get(['id', 'district_id', 'name', 'postal_code']);

        return $this->successResponse($towns);
    }

    public function technicianPositions(): JsonResponse
    {
        $positions = TechnicianPosition::query()
            ->active()
            ->orderBy('level')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'level', 'description']);

        return $this->successResponse($positions);
    }

    public function complaintCategories(): JsonResponse
    {
        $categories = ComplaintCategory::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);

        return $this->successResponse($categories);
    }

    public function serviceTypesByCategory(ComplaintCategory $category): JsonResponse
    {
        $serviceTypes = $category->serviceTypes()
            ->active()
            ->orderBy('name')
            ->get(['id', 'category_id', 'name', 'slug', 'estimated_duration_minutes', 'default_sla_hours']);

        return $this->successResponse($serviceTypes);
    }

    public function complaintPriorities(): JsonResponse
    {
        $defaultPriorityId = ComplaintPriority::defaultNormal()?->id;

        $priorities = ComplaintPriority::query()
            ->active()
            ->orderBy('severity_rank')
            ->get(['id', 'name', 'code', 'severity_rank', 'sla_response_hours', 'sla_resolution_hours', 'color_hex'])
            ->map(fn (ComplaintPriority $priority): array => [
                'id' => $priority->id,
                'name' => $priority->name,
                'code' => $priority->code,
                'severity_rank' => $priority->severity_rank,
                'sla_response_hours' => $priority->sla_response_hours,
                'sla_resolution_hours' => $priority->sla_resolution_hours,
                'color_hex' => $priority->color_hex,
                'is_default' => $defaultPriorityId !== null && (int) $priority->id === (int) $defaultPriorityId,
            ])
            ->values();

        return $this->successResponse($priorities);
    }

    public function materials(): JsonResponse
    {
        $materials = Material::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'part_code', 'default_unit', 'default_unit_cost', 'description']);

        return $this->successResponse($materials);
    }

    public function expenses(): JsonResponse
    {
        $expenses = Expense::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'default_price', 'description']);

        return $this->successResponse($expenses);
    }

    public function companyDetails(CompanyDetailService $companyDetailService): JsonResponse
    {
        return $this->successResponse($companyDetailService->toPublicArray());
    }

    public function banks(): JsonResponse
    {
        $banks = Bank::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return $this->successResponse($banks);
    }

    public function branchesByBank(Bank $bank): JsonResponse
    {
        $branches = $bank->branches()
            ->active()
            ->orderBy('name')
            ->get(['id', 'bank_id', 'name', 'code']);

        return $this->successResponse($branches);
    }

    public function worksiteAssets(Request $request, CustomerWorksite $worksite): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->isAdmin() || ($user->customerProfile !== null && (int) $worksite->customer_id === (int) $user->customerProfile->id)),
            403
        );

        $assets = CustomerAsset::query()
            ->where('worksite_id', $worksite->id)
            ->orderBy('asset_tag')
            ->get(['id', 'worksite_id', 'asset_tag', 'asset_type', 'brand', 'model', 'location_label', 'status']);

        return $this->successResponse($assets);
    }

    public function geocodeSearch(Request $request, GeoLocationService $geoService): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:200'],
        ]);

        return $this->successResponse($geoService->geocodeSearch($validated['q']));
    }

    public function reverseGeocode(Request $request, GeoLocationService $geoService): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $address = $geoService->reverseGeocode(
            (float) $validated['latitude'],
            (float) $validated['longitude']
        );

        return $this->successResponse([
            'address' => $address,
        ]);
    }
}
