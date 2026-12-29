<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\UpdateBillingItemsRequest;
use App\Http\Resources\V1\ServiceReportResource;
use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use App\Services\FieldMaintenanceService;
use App\Services\ServiceReportPdfService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ServiceReportPdfService $pdfService,
        private readonly FieldMaintenanceService $maintenanceService,
    ) {}

    public function show(ServiceReport $report): JsonResponse
    {
        $this->authorize('view', $report);

        $report->load([
            'serviceVisit.worksite.district',
            'serviceVisit.worksite.town',
            'serviceVisit.complaint.customer.user',
            'technician.user',
            'attachments',
            'materials',
            'expenses',
        ]);

        return $this->successResponse(new ServiceReportResource($report));
    }

    public function downloadPdf(ServiceReport $report): Response
    {
        $this->authorize('downloadPdf', $report);

        return $this->pdfService->downloadResponse($report);
    }

    public function generateBillingDocument(Request $request, ServiceReport $report): JsonResponse
    {
        $this->authorize('manageBilling', $report);

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:quotation,invoice'],
        ]);

        try {
            $updated = $this->maintenanceService->generateBillingDocument($report, $validated['type'], $request->user());
        } catch (DomainException $e) {
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }
        $updated->load([
            'serviceVisit.worksite.district',
            'serviceVisit.worksite.town',
            'serviceVisit.complaint.customer.user',
            'technician.user',
            'attachments',
            'materials',
            'expenses',
        ]);

        $label = $updated->billingDocumentLabel($validated['type']);
        $number = $updated->documentNumberFor($validated['type']);

        return $this->successResponse(
            new ServiceReportResource($updated),
            "{$label} {$number} generated."
        );
    }

    public function updateBillingItems(UpdateBillingItemsRequest $request, ServiceReport $report): JsonResponse
    {
        $validated = $request->validated();

        $updated = $this->maintenanceService->syncBillingItems(
            $report,
            $validated['materials'],
            $validated['expenses'],
            $request->user()
        );

        $updated->load([
            'serviceVisit.worksite.district',
            'serviceVisit.worksite.town',
            'serviceVisit.complaint.customer.user',
            'technician.user',
            'attachments',
            'materials',
            'expenses',
        ]);

        return $this->successResponse(
            new ServiceReportResource($updated),
            'Billing items updated.'
        );
    }

    public function downloadBillingDocumentPdf(Request $request, ServiceReport $report): Response
    {
        $this->authorize('downloadBillingDocument', $report);

        return $this->pdfService->downloadBillingDocumentResponse($report, $request->query('type'));
    }

    public function downloadPhoto(ServiceReport $report, ServiceReportAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->service_report_id === (int) $report->id, 404);
        $this->authorize('view', $report);

        return $this->maintenanceService->streamPhoto($attachment);
    }
}
