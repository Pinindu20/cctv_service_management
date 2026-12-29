<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\AddVisitProgressRequest;
use App\Http\Requests\Maintenance\StoreVisitExpenseRequest;
use App\Http\Requests\Maintenance\StoreVisitMaterialRequest;
use App\Http\Requests\Maintenance\SubmitServiceReportRequest;
use App\Http\Requests\Maintenance\UploadVisitPhotosRequest;
use App\Http\Resources\V1\AppointmentSummaryResource;
use App\Http\Resources\V1\ServiceReportResource;
use App\Models\ServiceReportExpense;
use App\Models\ServiceReportMaterial;
use App\Models\ServiceVisit;
use App\Services\ExpenseService;
use App\Services\FieldMaintenanceService;
use App\Services\MaterialService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisitExecutionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly FieldMaintenanceService $maintenanceService,
    ) {}

    public function show(Request $request, ServiceVisit $visit): JsonResponse
    {
        $this->authorize('view', $visit);

        $visit->load([
            'complaint.customer.user',
            'complaint.priority',
            'worksite.district',
            'worksite.town',
            'technician.user',
            'reportAttachments',
            'materials',
            'expenses',
            'report.attachments',
            'report.materials',
            'report.expenses',
        ]);

        return $this->successResponse([
            'visit' => new AppointmentSummaryResource($visit),
            'progress_updates' => $visit->progress_updates ?? [],
            'materials' => $visit->materials,
            'expenses' => $visit->expenses,
            'before_photos_count' => $visit->reportAttachments->where('photo_category', 'before')->count(),
            'after_photos_count' => $visit->reportAttachments->where('photo_category', 'after')->count(),
            'service_report' => $visit->report ? new ServiceReportResource($visit->report) : null,
        ]);
    }

    public function markEnRoute(Request $request, ServiceVisit $visit): JsonResponse
    {
        $this->authorize('execute', $visit);
        $updated = $this->maintenanceService->markEnRoute($visit, $request->user());

        return $this->successResponse(new AppointmentSummaryResource($updated), 'Marked On The Way.');
    }

    public function markArrived(Request $request, ServiceVisit $visit): JsonResponse
    {
        $this->authorize('execute', $visit);

        $validated = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $updated = $this->maintenanceService->markArrived(
            $visit,
            $request->user(),
            isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            isset($validated['longitude']) ? (float) $validated['longitude'] : null
        );

        return $this->successResponse(new AppointmentSummaryResource($updated), 'Checked in at worksite.');
    }

    public function startJob(Request $request, ServiceVisit $visit): JsonResponse
    {
        $this->authorize('execute', $visit);
        $updated = $this->maintenanceService->startJob($visit, $request->user());

        return $this->successResponse(new AppointmentSummaryResource($updated), 'Job started.');
    }

    public function addProgress(AddVisitProgressRequest $request, ServiceVisit $visit): JsonResponse
    {
        $updated = $this->maintenanceService->addProgressUpdate(
            $visit,
            $request->user(),
            $request->validated()['note']
        );

        return $this->successResponse([
            'progress_updates' => $updated->progress_updates ?? [],
        ], 'Progress update saved.');
    }

    public function uploadPhotos(UploadVisitPhotosRequest $request, ServiceVisit $visit): JsonResponse
    {
        $data = $request->validated();

        $photos = $this->maintenanceService->uploadPhotos(
            $visit,
            $request->user(),
            $data['photo_category'],
            $request->file('photos', []),
            $data['caption'] ?? null
        );

        return $this->createdResponse($photos->values(), 'Visit photos uploaded.');
    }

    public function addMaterial(StoreVisitMaterialRequest $request, ServiceVisit $visit): JsonResponse
    {
        $material = $this->maintenanceService->addMaterial($visit, $request->validated(), $request->user());

        return $this->createdResponse($material, 'Used material added.');
    }

    public function updateMaterial(Request $request, ServiceVisit $visit, ServiceReportMaterial $material): JsonResponse
    {
        abort_unless((int) $material->service_visit_id === (int) $visit->id, 404);
        $this->authorize('execute', $visit);

        $validated = $request->validate([
            'material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'material_name' => ['nullable', 'string', 'min:2', 'max:150'],
            'save_to_catalog' => ['sometimes', 'boolean'],
            'part_code' => ['nullable', 'string', 'max:60'],
            'quantity' => ['sometimes', 'numeric', 'min:0.01', 'max:9999'],
            'unit' => ['sometimes', 'string', 'max:30'],
            'unit_cost' => ['sometimes', 'numeric', 'min:0', 'max:9999999.99'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->maintenanceService->updateMaterial($material, $validated, $request->user());

        return $this->successResponse($updated, 'Used material updated.');
    }

    public function removeMaterial(ServiceVisit $visit, ServiceReportMaterial $material): JsonResponse
    {
        abort_unless((int) $material->service_visit_id === (int) $visit->id, 404);
        $this->authorize('execute', $visit);

        $this->maintenanceService->removeMaterial($material);

        return $this->successResponse(null, 'Material removed.');
    }

    public function storeCatalogMaterial(Request $request, MaterialService $materialService): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'part_code' => ['nullable', 'string', 'max:60'],
            'default_unit' => ['nullable', 'string', 'max:30'],
            'default_unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $material = $materialService->findOrCreateByName($validated, $request->user());

        return $this->createdResponse([
            'id' => $material->id,
            'name' => $material->name,
            'part_code' => $material->part_code,
            'default_unit' => $material->default_unit,
            'default_unit_cost' => $material->default_unit_cost,
            'description' => $material->description,
        ], 'Material added to catalog.');
    }

    public function addExpense(StoreVisitExpenseRequest $request, ServiceVisit $visit): JsonResponse
    {
        $expense = $this->maintenanceService->addExpense($visit, $request->validated(), $request->user());

        return $this->createdResponse($expense, 'Expense added to job.');
    }

    public function updateExpense(Request $request, ServiceVisit $visit, ServiceReportExpense $expense): JsonResponse
    {
        abort_unless((int) $expense->service_visit_id === (int) $visit->id, 404);
        $this->authorize('execute', $visit);

        $validated = $request->validate([
            'expense_id' => ['nullable', 'integer', 'exists:expenses,id'],
            'expense_name' => ['nullable', 'string', 'min:2', 'max:150'],
            'save_to_catalog' => ['sometimes', 'boolean'],
            'price' => ['sometimes', 'numeric', 'min:0', 'max:9999999.99'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->maintenanceService->updateExpense($expense, $validated, $request->user());

        return $this->successResponse($updated, 'Expense updated.');
    }

    public function removeExpense(ServiceVisit $visit, ServiceReportExpense $expense): JsonResponse
    {
        abort_unless((int) $expense->service_visit_id === (int) $visit->id, 404);
        $this->authorize('execute', $visit);

        $this->maintenanceService->removeExpense($expense);

        return $this->successResponse(null, 'Expense removed.');
    }

    public function storeCatalogExpense(Request $request, ExpenseService $expenseService): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'default_price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $expense = $expenseService->findOrCreateByName($validated, $request->user());

        return $this->createdResponse([
            'id' => $expense->id,
            'name' => $expense->name,
            'default_price' => $expense->default_price,
            'description' => $expense->description,
        ], 'Expense added to catalog.');
    }

    public function complete(SubmitServiceReportRequest $request, ServiceVisit $visit): JsonResponse
    {
        try {
            $report = $this->maintenanceService->completeJobAndSubmitReport(
                $visit,
                $request->user(),
                $request->validated(),
                $request->file('before_photos', []),
                $request->file('after_photos', []),
                $request->file('customer_signature')
            );
        } catch (DomainException $e) {
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }

        return $this->createdResponse(
            new ServiceReportResource($report),
            "Service Report {$report->report_number} submitted successfully."
        );
    }
}
