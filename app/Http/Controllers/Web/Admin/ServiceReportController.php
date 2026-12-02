<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use App\Models\Technician;
use App\Services\FieldMaintenanceService;
use App\Services\ServiceReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceReportController extends Controller
{
    public function __construct(
        private readonly ServiceReportPdfService $pdfService,
        private readonly FieldMaintenanceService $maintenanceService,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'outcome' => $request->string('outcome')->toString(),
            'technician_id' => $request->input('technician_id'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
        ];

        $reports = ServiceReport::query()
            ->with([
                'serviceVisit.worksite',
                'serviceVisit.complaint.customer.user',
                'technician.user',
                'materials',
                'attachments',
            ])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $term = '%'.$filters['search'].'%';
                $query->where(function ($inner) use ($term): void {
                    $inner->where('report_number', 'like', $term)
                        ->orWhereHas('serviceVisit.complaint', fn ($q) => $q->where('complaint_number', 'like', $term)->orWhere('title', 'like', $term))
                        ->orWhereHas('serviceVisit.worksite', fn ($q) => $q->where('site_name', 'like', $term));
                });
            })
            ->when($filters['outcome'] !== '', fn ($q) => $q->where('resolution_outcome', $filters['outcome']))
            ->when($filters['technician_id'], fn ($q, $id) => $q->where('technician_id', $id))
            ->when($filters['date_from'], fn ($q, $date) => $q->whereDate('submitted_at', '>=', $date))
            ->when($filters['date_to'], fn ($q, $date) => $q->whereDate('submitted_at', '<=', $date))
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        $technicians = Technician::query()->approved()->with('user:id,name')->get(['id', 'user_id', 'employee_code']);

        return view('admin.reports.index', compact('reports', 'filters', 'technicians'));
    }

    public function show(ServiceReport $report): View
    {
        Gate::authorize('view', $report);

        $report->load([
            'serviceVisit.worksite.district',
            'serviceVisit.worksite.town',
            'serviceVisit.complaint.customer.user',
            'serviceVisit.complaint.category',
            'serviceVisit.complaint.serviceType',
            'serviceVisit.complaint.priority',
            'serviceVisit.complaint.feedback',
            'technician.user',
            'technician.position',
            'attachments',
            'materials',
        ]);

        return view('admin.reports.show', compact('report'));
    }

    public function downloadPdf(ServiceReport $report): Response
    {
        Gate::authorize('downloadPdf', $report);

        return $this->pdfService->downloadResponse($report);
    }

    public function viewPhoto(ServiceReport $report, ServiceReportAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->service_report_id === (int) $report->id, 404);
        Gate::authorize('view', $report);

        return $this->maintenanceService->streamPhoto($attachment);
    }
}
