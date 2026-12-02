<?php

namespace App\Http\Controllers\Web\Technician;

use App\Enums\ComplaintStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Complaint\StoreComplaintCommentRequest;
use App\Http\Requests\Complaint\UpdateComplaintStatusRequest;
use App\Http\Requests\Complaint\UploadComplaintAttachmentRequest;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintAttachmentService;
use App\Services\ComplaintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplaintController extends Controller
{
    public function __construct(
        private readonly ComplaintService $complaintService,
        private readonly ComplaintAssignmentService $assignmentService,
        private readonly ComplaintAttachmentService $attachmentService,
    ) {}

    public function index(Request $request): View
    {
        $technician = $request->user()->technicianProfile;
        abort_unless($technician !== null, 403);

        $assignedComplaints = Complaint::query()
            ->with(['customer.user', 'worksite.district', 'worksite.town', 'category', 'serviceType', 'priority'])
            ->whereHas('activeAssignment', fn ($q) => $q->where('technician_id', $technician->id))
            ->latest()
            ->paginate(10, ['*'], 'assigned_page')
            ->withQueryString();

        $areaOnly = $request->boolean('area_only');

        $availableComplaints = $technician->isApproved()
            ? $this->assignmentService
                ->getAvailableComplaintsQuery($technician, $areaOnly)
                ->paginate(10, ['*'], 'available_page')
                ->withQueryString()
            : collect();

        return view('technician.complaints.index', compact(
            'technician',
            'assignedComplaints',
            'availableComplaints',
            'areaOnly',
        ));
    }

    public function show(Request $request, Complaint $complaint): View
    {
        Gate::authorize('view', $complaint);

        $technician = $request->user()->technicianProfile;

        $complaint->load([
            'customer.user',
            'worksite.district',
            'worksite.town',
            'asset',
            'category',
            'serviceType',
            'priority',
            'activeAssignment.technician.user',
            'attachments.uploadedBy',
            'appointmentProposals.technician.user',
            'appointmentProposals.proposedBy',
            'appointmentProposals.serviceVisit',
            'serviceVisits.technician.user',
            'serviceVisits.report',
            'statusHistories.changedBy',
            'comments.author',
        ]);

        return view('technician.complaints.show', compact('complaint', 'technician'));
    }

    public function accept(Request $request, Complaint $complaint): RedirectResponse
    {
        Gate::authorize('accept', $complaint);

        $technician = $request->user()->technicianProfile;

        $this->assignmentService->acceptByTechnician(
            $complaint,
            $technician,
            $request->user(),
            $request->input('notes')
        );

        return redirect()
            ->route('technician.complaints.show', $complaint)
            ->with('success', "You accepted complaint {$complaint->complaint_number}.");
    }

    public function updateStatus(UpdateComplaintStatusRequest $request, Complaint $complaint): RedirectResponse
    {
        $target = ComplaintStatus::from($request->validated()['status']);

        $allowedTechnicianTargets = [
            ComplaintStatus::Scheduled,
            ComplaintStatus::InProgress,
            ComplaintStatus::CompletedAwaitingConfirmation,
            ComplaintStatus::AdminReviewRequired,
        ];

        if (! in_array($target, $allowedTechnicianTargets, true)) {
            throw new DomainException(
                'Technicians may only update field work to Scheduled, In Progress, Completed Awaiting Confirmation, or Admin Review Required.',
                'TECHNICIAN_STATUS_RESTRICTED',
                422
            );
        }

        $this->complaintService->transitionStatus(
            $complaint,
            $target,
            $request->user(),
            $request->validated()['reason'] ?? null
        );

        return back()->with('success', 'Complaint status updated to '.$target->label().'.');
    }

    public function storeComment(StoreComplaintCommentRequest $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validated();

        $this->complaintService->addComment(
            $complaint,
            $request->user(),
            $data['body'],
            (bool) ($data['is_internal'] ?? false)
        );

        return back()->with('success', 'Comment posted.');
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
