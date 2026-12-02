<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Complaint\AssignTechnicianRequest;
use App\Http\Requests\Complaint\CancelComplaintRequest;
use App\Http\Requests\Complaint\ReopenComplaintRequest;
use App\Http\Requests\Complaint\StoreComplaintCommentRequest;
use App\Http\Requests\Complaint\UpdateComplaintStatusRequest;
use App\Http\Requests\Complaint\UploadComplaintAttachmentRequest;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\Customer;
use App\Models\Technician;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintAttachmentService;
use App\Services\ComplaintService;
use App\Services\TechnicianServiceAreaService;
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
        private readonly TechnicianServiceAreaService $serviceAreaService,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'status' => $request->string('status')->toString(),
            'category_id' => $request->input('category_id'),
            'priority_id' => $request->input('priority_id'),
            'customer_id' => $request->input('customer_id'),
            'technician_id' => $request->input('technician_id'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
        ];

        $complaints = Complaint::query()
            ->with([
                'customer.user',
                'worksite.district',
                'worksite.town',
                'category',
                'serviceType',
                'priority',
                'activeAssignment.technician.user',
            ])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $term = '%'.$filters['search'].'%';
                $query->where(function ($inner) use ($term): void {
                    $inner->where('complaint_number', 'like', $term)
                        ->orWhere('title', 'like', $term)
                        ->orWhereHas('customer.user', fn ($q) => $q->where('name', 'like', $term))
                        ->orWhereHas('worksite', fn ($q) => $q->where('site_name', 'like', $term));
                });
            })
            ->when($filters['status'] !== '', fn ($q) => $q->where('current_status', $filters['status']))
            ->when($filters['category_id'], fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['priority_id'], fn ($q, $id) => $q->where('priority_id', $id))
            ->when($filters['customer_id'], fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['technician_id'], function ($q, $techId): void {
                $q->whereHas('activeAssignment', fn ($a) => $a->where('technician_id', $techId));
            })
            ->when($filters['date_from'], fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'], fn ($q, $date) => $q->whereDate('created_at', '<=', $date))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $categories = ComplaintCategory::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
        $priorities = ComplaintPriority::query()->orderBy('severity_rank')->get(['id', 'name']);
        $customers = Customer::query()->with('user:id,name')->orderBy('customer_code')->get(['id', 'user_id', 'customer_code']);
        $technicians = Technician::query()->approved()->with('user:id,name')->get(['id', 'user_id', 'employee_code']);

        return view('admin.complaints.index', compact(
            'complaints',
            'filters',
            'categories',
            'priorities',
            'customers',
            'technicians',
        ));
    }

    public function show(Complaint $complaint): View
    {
        $complaint->load([
            'customer.user',
            'worksite.district',
            'worksite.town',
            'asset',
            'category',
            'serviceType',
            'priority',
            'activeAssignment.technician.user',
            'activeAssignment.technician.position',
            'assignments.technician.user',
            'assignments.assignedBy',
            'attachments.uploadedBy',
            'appointmentProposals.technician.user',
            'appointmentProposals.proposedBy',
            'appointmentProposals.serviceVisit',
            'serviceVisits.technician.user',
            'serviceVisits.report.attachments',
            'serviceVisits.report.materials',
            'statusHistories.changedBy',
            'comments.author',
            'cancelledBy',
            'feedback',
        ]);

        $priorities = ComplaintPriority::query()->active()->orderBy('severity_rank')->get();

        $approvedTechnicians = Technician::query()
            ->approved()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->with(['user:id,name,phone', 'position:id,name'])
            ->get();

        $suggestedTechnicians = $complaint->worksite?->district_id
            ? $this->serviceAreaService->suggestTechniciansForLocation(
                (int) $complaint->worksite->district_id,
                $complaint->worksite->town_id ? (int) $complaint->worksite->town_id : null
            )
            : collect();

        return view('admin.complaints.show', compact(
            'complaint',
            'priorities',
            'approvedTechnicians',
            'suggestedTechnicians',
        ));
    }

    public function assign(AssignTechnicianRequest $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validated();

        $this->assignmentService->assignTechnician(
            $complaint,
            (int) $data['technician_id'],
            $request->user(),
            $data['notes'] ?? null,
            $data['reassignment_reason'] ?? null
        );

        return back()->with('success', 'Technician assigned to complaint successfully.');
    }

    public function toggleOpenAcceptance(Request $request, Complaint $complaint): RedirectResponse
    {
        Gate::authorize('assign', $complaint);

        $validated = $request->validate([
            'is_open_for_acceptance' => ['required', 'boolean'],
        ]);

        $this->complaintService->toggleOpenForAcceptance(
            $complaint,
            (bool) $validated['is_open_for_acceptance'],
            $request->user()
        );

        return back()->with('success', 'Technician self-acceptance setting updated.');
    }

    public function updatePriority(Request $request, Complaint $complaint): RedirectResponse
    {
        Gate::authorize('updateStatus', $complaint);

        $validated = $request->validate([
            'priority_id' => ['required', 'integer', 'exists:complaint_priorities,id'],
        ]);

        $this->complaintService->updatePriority($complaint, (int) $validated['priority_id'], $request->user());

        return back()->with('success', 'Complaint priority updated.');
    }

    public function updateStatus(UpdateComplaintStatusRequest $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validated();

        $this->complaintService->transitionStatus(
            $complaint,
            ComplaintStatus::from($data['status']),
            $request->user(),
            $data['reason'] ?? null
        );

        return back()->with('success', 'Complaint status updated.');
    }

    public function cancel(CancelComplaintRequest $request, Complaint $complaint): RedirectResponse
    {
        $this->complaintService->cancelComplaint(
            $complaint,
            $request->user(),
            $request->validated()['reason']
        );

        return back()->with('success', 'Complaint cancelled.');
    }

    public function reopen(ReopenComplaintRequest $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validated();

        $this->complaintService->reopenComplaint(
            $complaint,
            $request->user(),
            $data['reason'],
            (bool) ($data['is_open_for_acceptance'] ?? false)
        );

        return back()->with('success', 'Complaint reopened.');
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
