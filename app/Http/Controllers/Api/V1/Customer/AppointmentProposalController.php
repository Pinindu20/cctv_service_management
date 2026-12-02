<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\AppointmentProposalStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\RejectAppointmentProposalRequest;
use App\Http\Resources\V1\AppointmentProposalResource;
use App\Http\Resources\V1\AppointmentSummaryResource;
use App\Models\Complaint;
use App\Models\ComplaintAppointmentProposal;
use App\Services\AppointmentSchedulingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentProposalController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AppointmentSchedulingService $schedulingService,
    ) {}

    public function index(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorize('view', $complaint);

        $proposals = $complaint->appointmentProposals()
            ->with(['technician.user', 'proposedBy'])
            ->get();

        return $this->successResponse(AppointmentProposalResource::collection($proposals));
    }

    public function accept(Request $request, ComplaintAppointmentProposal $proposal): JsonResponse
    {
        $this->authorize('accept', $proposal);

        $visit = $this->schedulingService->acceptProposal($proposal, $request->user());

        return $this->successResponse([
            'proposal' => new AppointmentProposalResource($proposal->fresh(['technician.user', 'proposedBy'])),
            'appointment' => new AppointmentSummaryResource($visit),
        ], 'Appointment accepted and scheduled.');
    }

    public function reject(RejectAppointmentProposalRequest $request, ComplaintAppointmentProposal $proposal): JsonResponse
    {
        $updated = $this->schedulingService->rejectProposal(
            $proposal,
            $request->user(),
            $request->validated()['reason']
        );

        return $this->successResponse(
            new AppointmentProposalResource($updated->load(['technician.user', 'proposedBy'])),
            'Reschedule request recorded.'
        );
    }

    public function respond(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorize('view', $complaint);

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['accept', 'reject'])],
            'proposal_id' => ['nullable', 'integer'],
            'rejection_reason' => ['nullable', 'string', 'min:3', 'max:1000'],
            'reason' => ['nullable', 'string', 'min:3', 'max:1000'],
        ]);

        $proposalQuery = $complaint->appointmentProposals();
        $proposal = ! empty($validated['proposal_id'])
            ? $proposalQuery->whereKey($validated['proposal_id'])->first()
            : $proposalQuery->where('status', AppointmentProposalStatus::PendingCustomerApproval->value)->latest('id')->first();

        if (! $proposal) {
            throw new DomainException(
                'No pending appointment proposal found for this complaint.',
                'PROPOSAL_NOT_FOUND',
                404
            );
        }

        if ($validated['action'] === 'accept') {
            $this->authorize('accept', $proposal);
            $visit = $this->schedulingService->acceptProposal($proposal, $request->user());

            return $this->successResponse([
                'proposal' => new AppointmentProposalResource($proposal->fresh(['technician.user', 'proposedBy'])),
                'appointment' => new AppointmentSummaryResource($visit),
            ], 'Appointment accepted and scheduled.');
        }

        $reason = $validated['rejection_reason'] ?? $validated['reason'] ?? '';
        if (trim($reason) === '') {
            throw new DomainException(
                'A rejection reason is required when requesting a reschedule.',
                'VALIDATION_ERROR',
                422,
                ['rejection_reason' => ['The rejection reason field is required when action is reject.']]
            );
        }

        $this->authorize('reject', $proposal);
        $updated = $this->schedulingService->rejectProposal($proposal, $request->user(), $reason);

        return $this->successResponse(
            new AppointmentProposalResource($updated->load(['technician.user', 'proposedBy'])),
            'Reschedule request recorded.'
        );
    }
}
