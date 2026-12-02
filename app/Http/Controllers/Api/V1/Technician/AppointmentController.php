<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\StoreAppointmentProposalRequest;
use App\Http\Resources\V1\AppointmentProposalResource;
use App\Http\Resources\V1\AppointmentSummaryResource;
use App\Models\Complaint;
use App\Models\ServiceVisit;
use App\Services\AppointmentSchedulingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AppointmentSchedulingService $schedulingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;

        $visits = ServiceVisit::query()
            ->with(['complaint', 'worksite', 'technician.user', 'report'])
            ->where('technician_id', $technician->id)
            ->orderBy('scheduled_start_at')
            ->paginate(15);

        return $this->paginatedResponse(AppointmentSummaryResource::collection($visits));
    }

    public function propose(StoreAppointmentProposalRequest $request, Complaint $complaint): JsonResponse
    {
        $technician = $request->user()->technicianProfile;

        $proposal = $this->schedulingService->proposeByTechnician(
            $complaint,
            $technician,
            $request->user(),
            $request->validated()
        );

        return $this->createdResponse(
            new AppointmentProposalResource($proposal),
            "Appointment proposal Attempt #{$proposal->attempt_number} sent to customer."
        );
    }
}
