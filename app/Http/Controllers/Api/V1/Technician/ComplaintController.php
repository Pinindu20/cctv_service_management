<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Enums\ComplaintStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Complaint\UpdateComplaintStatusRequest;
use App\Http\Resources\V1\ComplaintResource;
use App\Http\Resources\V1\ComplaintSummaryResource;
use App\Models\Complaint;
use App\Services\ComplaintAssignmentService;
use App\Services\ComplaintService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComplaintController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ComplaintService $complaintService,
        private readonly ComplaintAssignmentService $assignmentService,
    ) {}

    public function assigned(Request $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        $status = $request->string('status')->toString();

        $complaints = Complaint::query()
            ->with(['worksite.district', 'worksite.town', 'category', 'serviceType', 'priority'])
            ->whereHas('activeAssignment', fn ($q) => $q->where('technician_id', $technician->id))
            ->when($status !== '', fn ($q) => $q->where('current_status', $status))
            ->latest()
            ->paginate(15);

        return $this->paginatedResponse(ComplaintSummaryResource::collection($complaints));
    }

    public function available(Request $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        $areaOnly = $request->boolean('area_only');

        $complaints = $this->assignmentService
            ->getAvailableComplaintsQuery($technician, $areaOnly)
            ->paginate(15);

        return $this->paginatedResponse(ComplaintSummaryResource::collection($complaints));
    }

    public function show(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorize('view', $complaint);

        return $this->successResponse(
            new ComplaintResource($complaint->load($this->detailRelations()))
        );
    }

    public function accept(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorize('accept', $complaint);

        $technician = $request->user()->technicianProfile;

        $this->assignmentService->acceptByTechnician(
            $complaint,
            $technician,
            $request->user(),
            $request->input('notes')
        );

        return $this->successResponse(
            new ComplaintResource($complaint->fresh($this->detailRelations())),
            'Complaint accepted successfully.'
        );
    }

    public function updateStatus(UpdateComplaintStatusRequest $request, Complaint $complaint): JsonResponse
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

        $updated = $this->complaintService->transitionStatus(
            $complaint,
            $target,
            $request->user(),
            $request->validated()['reason'] ?? null
        );

        return $this->successResponse(
            new ComplaintResource($updated->load($this->detailRelations())),
            'Complaint status updated.'
        );
    }

    /**
     * @return list<string>
     */
    private function detailRelations(): array
    {
        return [
            'customer.user',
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
            'serviceVisits.technician.user',
            'serviceVisits.report.expenses',
            'statusHistories.changedBy',
            'comments.author',
        ];
    }
}
