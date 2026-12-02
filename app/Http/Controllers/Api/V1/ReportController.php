<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ServiceReportResource;
use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use App\Services\FieldMaintenanceService;
use App\Services\ServiceReportPdfService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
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
        ]);

        return $this->successResponse(new ServiceReportResource($report));
    }

    public function downloadPdf(ServiceReport $report): Response
    {
        $this->authorize('downloadPdf', $report);

        return $this->pdfService->downloadResponse($report);
    }

    public function downloadPhoto(ServiceReport $report, ServiceReportAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->service_report_id === (int) $report->id, 404);
        $this->authorize('view', $report);

        return $this->maintenanceService->streamPhoto($attachment);
    }
}
