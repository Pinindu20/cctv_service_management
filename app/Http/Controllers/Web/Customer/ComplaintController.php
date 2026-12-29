<?php

namespace App\Http\Controllers\Web\Customer;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Complaint\CancelComplaintRequest;
use App\Http\Requests\Complaint\ReopenComplaintRequest;
use App\Http\Requests\Complaint\StoreComplaintCommentRequest;
use App\Http\Requests\Complaint\StoreComplaintRequest;
use App\Http\Requests\Complaint\UploadComplaintAttachmentRequest;
use App\Http\Requests\Maintenance\RequestInspectionRequest;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use App\Services\ComplaintAttachmentService;
use App\Services\ComplaintService;
use App\Services\FieldMaintenanceService;
use App\Services\LocationTrackingService;
use App\Services\ServiceReportPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplaintController extends Controller
{
    public function __construct(
        private readonly ComplaintService $complaintService,
        private readonly ComplaintAttachmentService $attachmentService,
        private readonly FieldMaintenanceService $maintenanceService,
        private readonly ServiceReportPdfService $pdfService,
        private readonly LocationTrackingService $trackingService,
    ) {}

    public function index(Request $request): View
    {
        $customer = $request->user()->customerProfile;
        $status = $request->string('status')->toString();
        $search = $request->string('search')->trim()->toString();

        $complaints = $customer->complaints()
            ->with(['worksite', 'category', 'serviceType', 'priority', 'activeAssignment.technician.user', 'feedback'])
            ->when($status !== '', fn ($q) => $q->where('current_status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(function ($inner) use ($term): void {
                    $inner->where('complaint_number', 'like', $term)
                        ->orWhere('title', 'like', $term);
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('customer.complaints.index', compact('complaints', 'status', 'search'));
    }

    public function create(Request $request): View
    {
        $customer = $request->user()->customerProfile;

        $worksites = $customer->worksites()
            ->where('is_active', true)
            ->with(['district:id,name', 'town:id,name', 'assets:id,worksite_id,asset_tag,asset_type,brand,model,location_label'])
            ->orderBy('site_name')
            ->get();

        $categories = ComplaintCategory::query()
            ->active()
            ->with(['serviceTypes' => fn ($q) => $q->active()->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $priorities = ComplaintPriority::query()
            ->active()
            ->orderBy('severity_rank')
            ->get();

        $defaultPriorityId = ComplaintPriority::defaultNormal()?->id ?? $priorities->first()?->id;

        return view('customer.complaints.create', compact('worksites', 'categories', 'priorities', 'defaultPriorityId'));
    }

    public function store(StoreComplaintRequest $request): RedirectResponse
    {
        $complaint = $this->complaintService->createComplaint(
            $request->user(),
            array_merge($request->validated(), ['source_channel' => 'web_portal']),
            $request->file('attachments', [])
        );

        return redirect()
            ->route('customer.complaints.show', $complaint)
            ->with('success', "Complaint {$complaint->complaint_number} submitted successfully.");
    }

    public function show(Request $request, Complaint $complaint): View
    {
        Gate::authorize('view', $complaint);

        $complaint->load([
            'worksite.district',
            'worksite.town',
            'asset',
            'category',
            'serviceType',
            'priority',
            'activeAssignment.technician.user',
            'activeAssignment.technician.position',
            'attachments.uploadedBy',
            'appointmentProposals.technician.user',
            'appointmentProposals.proposedBy',
            'appointmentProposals.serviceVisit',
            'serviceVisits.technician.user',
            'serviceVisits.report.attachments',
            'serviceVisits.report.materials',
            'serviceVisits.report.expenses',
            'statusHistories.changedBy',
            'comments' => fn ($q) => $q->visibleToCustomer()->with('author')->latest(),
            'feedback',
        ]);

        return view('customer.complaints.show', compact('complaint'));
    }

    public function cancel(CancelComplaintRequest $request, Complaint $complaint): RedirectResponse
    {
        $this->complaintService->cancelComplaint(
            $complaint,
            $request->user(),
            $request->validated()['reason']
        );

        return back()->with('success', 'Complaint has been cancelled.');
    }

    public function reopen(ReopenComplaintRequest $request, Complaint $complaint): RedirectResponse
    {
        $this->complaintService->reopenComplaint(
            $complaint,
            $request->user(),
            $request->validated()['reason']
        );

        return back()->with('success', 'Complaint has been reopened for follow-up.');
    }

    public function confirmCompletion(Request $request, Complaint $complaint): RedirectResponse
    {
        Gate::authorize('updateStatus', $complaint);

        $this->complaintService->transitionStatus(
            $complaint,
            ComplaintStatus::Completed,
            $request->user(),
            'Completion confirmed by customer.'
        );

        return back()->with('success', 'Complaint marked as completed. Thank you for confirming!');
    }

    public function requestInspection(RequestInspectionRequest $request, Complaint $complaint): RedirectResponse
    {
        $this->maintenanceService->requestFurtherInspection(
            $complaint,
            $request->user(),
            $request->validated()['reason']
        );

        return back()->with('success', 'Further inspection requested. Admin and Technician have been notified.');
    }

    public function downloadReportPdf(Complaint $complaint, ServiceReport $report): Response
    {
        abort_unless((int) $report->serviceVisit?->complaint_id === (int) $complaint->id, 404);
        Gate::authorize('downloadPdf', $report);

        return $this->pdfService->downloadResponse($report);
    }

    public function previewBillingDocument(Request $request, Complaint $complaint, ServiceReport $report): Response
    {
        abort_unless((int) $report->serviceVisit?->complaint_id === (int) $complaint->id, 404);
        Gate::authorize('downloadPdf', $report);

        return $this->pdfService->previewBillingDocumentResponse($report, $request->query('type'));
    }

    public function downloadBillingDocument(Request $request, Complaint $complaint, ServiceReport $report): Response
    {
        abort_unless((int) $report->serviceVisit?->complaint_id === (int) $complaint->id, 404);
        Gate::authorize('downloadPdf', $report);

        return $this->pdfService->downloadBillingDocumentResponse($report, $request->query('type'));
    }

    public function viewReportPhoto(Complaint $complaint, ServiceReport $report, ServiceReportAttachment $attachment): StreamedResponse
    {
        abort_unless(
            (int) $report->serviceVisit?->complaint_id === (int) $complaint->id
            && (int) $attachment->service_report_id === (int) $report->id,
            404
        );
        Gate::authorize('view', $report);

        return $this->maintenanceService->streamPhoto($attachment);
    }

    public function trackingStatus(Request $request, Complaint $complaint): JsonResponse
    {
        return response()->json(
            $this->trackingService->getCustomerAssignedTechnicianLocation($request->user(), $complaint)
        );
    }

    public function storeComment(StoreComplaintCommentRequest $request, Complaint $complaint): RedirectResponse
    {
        $this->complaintService->addComment(
            $complaint,
            $request->user(),
            $request->validated()['body'],
            false
        );

        return back()->with('success', 'Comment added.');
    }

    public function storeAttachment(UploadComplaintAttachmentRequest $request, Complaint $complaint): RedirectResponse
    {
        $this->attachmentService->storeMany(
            $complaint,
            $request->user(),
            $request->file('attachments', [])
        );

        return back()->with('success', 'Attachment(s) uploaded.');
    }

    public function downloadAttachment(Complaint $complaint, ComplaintAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->complaint_id === (int) $complaint->id, 404);
        Gate::authorize('download', $attachment);

        return $this->attachmentService->streamAttachment($attachment);
    }

    public function destroyAttachment(Complaint $complaint, ComplaintAttachment $attachment): RedirectResponse
    {
        abort_unless((int) $attachment->complaint_id === (int) $complaint->id, 404);
        Gate::authorize('delete', $attachment);

        $this->attachmentService->deleteAttachment($attachment);

        return back()->with('success', 'Attachment deleted.');
    }
}
