<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Complaint\CancelComplaintRequest;
use App\Http\Requests\Complaint\ReopenComplaintRequest;
use App\Http\Requests\Complaint\StoreComplaintRequest;
use App\Http\Requests\Maintenance\RequestInspectionRequest;
use App\Http\Resources\V1\ComplaintResource;
use App\Http\Resources\V1\ComplaintSummaryResource;
use App\Models\Complaint;
use App\Services\ComplaintService;
use App\Services\FieldMaintenanceService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComplaintController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ComplaintService $complaintService,
        private readonly FieldMaintenanceService $maintenanceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        $status = $request->string('status')->toString();
        $categoryId = $request->input('category_id');

        $complaints = $customer->complaints()
            ->with(['worksite', 'category', 'serviceType', 'priority', 'activeAssignment.technician.user', 'feedback'])
            ->when($status !== '', fn ($q) => $q->where('current_status', $status))
            ->when($categoryId, fn ($q, $id) => $q->where('category_id', $id))
            ->latest()
            ->paginate(15);

        return $this->paginatedResponse(ComplaintSummaryResource::collection($complaints));
    }

    public function store(StoreComplaintRequest $request): JsonResponse
    {
        $complaint = $this->complaintService->createComplaint(
            $request->user(),
            array_merge($request->validated(), ['source_channel' => $request->input('source_channel', 'flutter_app')]),
            $request->file('attachments', [])
        );

        return $this->createdResponse(
            new ComplaintResource($complaint->load($this->detailRelations())),
            'Complaint submitted successfully.'
        );
    }

    public function show(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorize('view', $complaint);

        return $this->successResponse(
            new ComplaintResource($complaint->load($this->detailRelations()))
        );
    }

    public function cancel(CancelComplaintRequest $request, Complaint $complaint): JsonResponse
    {
        $updated = $this->complaintService->cancelComplaint(
            $complaint,
            $request->user(),
            $request->validated()['reason']
        );

        return $this->successResponse(
            new ComplaintResource($updated->load($this->detailRelations())),
            'Complaint cancelled.'
        );
    }

    public function reopen(ReopenComplaintRequest $request, Complaint $complaint): JsonResponse
    {
        $updated = $this->complaintService->reopenComplaint(
            $complaint,
            $request->user(),
            $request->validated()['reason']
        );

        return $this->successResponse(
            new ComplaintResource($updated->load($this->detailRelations())),
            'Complaint reopened.'
        );
    }

    public function confirmCompletion(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorize('updateStatus', $complaint);

        $updated = $this->complaintService->transitionStatus(
            $complaint,
            ComplaintStatus::Completed,
            $request->user(),
            'Completion confirmed by customer.'
        );

        return $this->successResponse(
            new ComplaintResource($updated->load($this->detailRelations())),
            'Complaint completion confirmed.'
        );
    }

    public function requestInspection(RequestInspectionRequest $request, Complaint $complaint): JsonResponse
    {
        $updated = $this->maintenanceService->requestFurtherInspection(
            $complaint,
            $request->user(),
            $request->validated()['reason']
        );

        return $this->successResponse(
            new ComplaintResource($updated->load($this->detailRelations())),
            'Further inspection requested. Admin and Technician notified.'
        );
    }

    public function completionConfirmation(Request $request, Complaint $complaint): JsonResponse
    {
        $this->authorize('updateStatus', $complaint);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:confirm,request_inspection'],
            'reason' => ['required_if:action,request_inspection', 'nullable', 'string', 'min:5', 'max:500'],
        ]);

        if ($validated['action'] === 'confirm') {
            $updated = $this->complaintService->transitionStatus(
                $complaint,
                ComplaintStatus::Completed,
                $request->user(),
                'Completion confirmed by customer.'
            );

            return $this->successResponse(
                new ComplaintResource($updated->load($this->detailRelations())),
                'Complaint completion confirmed.'
            );
        }

        $updated = $this->maintenanceService->requestFurtherInspection(
            $complaint,
            $request->user(),
            $validated['reason']
        );

        return $this->successResponse(
            new ComplaintResource($updated->load($this->detailRelations())),
            'Further inspection requested. Admin and Technician notified.'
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
            'serviceVisits.report.attachments',
            'serviceVisits.report.materials',
            'serviceVisits.report.expenses',
            'statusHistories.changedBy',
            'comments.author',
            'feedback',
        ];
    }
}
