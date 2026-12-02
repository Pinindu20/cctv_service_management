<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Enums\ComplaintStatus;
use App\Enums\ServiceVisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\AppointmentSummaryResource;
use App\Http\Resources\V1\TechnicianResource;
use App\Http\Resources\V1\UserResource;
use App\Models\Complaint;
use App\Models\ComplaintFeedback;
use App\Models\ServiceVisit;
use App\Services\ComplaintAssignmentService;
use App\Services\LocationTrackingService;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProfileService $profileService,
        private readonly ComplaintAssignmentService $assignmentService,
        private readonly LocationTrackingService $trackingService,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $technician = $user->technicianProfile->load(['position', 'district', 'town', 'serviceAreas.district', 'serviceAreas.town']);

        $assignedBase = Complaint::query()
            ->whereHas('activeAssignment', fn ($q) => $q->where('technician_id', $technician->id));

        $completedStatuses = [
            ComplaintStatus::Completed->value,
            ComplaintStatus::Resolved->value,
            ComplaintStatus::Closed->value,
            ComplaintStatus::Cancelled->value,
        ];

        $upcomingVisits = ServiceVisit::query()
            ->where('technician_id', $technician->id)
            ->whereIn('status', [
                ServiceVisitStatus::Scheduled->value,
                ServiceVisitStatus::EnRoute->value,
                ServiceVisitStatus::Arrived->value,
                ServiceVisitStatus::InProgress->value,
            ])
            ->with(['complaint', 'worksite.district', 'worksite.town', 'technician.user', 'report'])
            ->orderBy('scheduled_start_at')
            ->limit(10)
            ->get();

        $avgRating = ComplaintFeedback::query()
            ->whereHas('complaint.activeAssignment', fn ($q) => $q->where('technician_id', $technician->id))
            ->avg('technician_rating');

        return $this->successResponse([
            'technician' => new TechnicianResource($technician),
            'metrics' => [
                'assigned_complaints' => (clone $assignedBase)->count(),
                'active_assigned_complaints' => (clone $assignedBase)->whereNotIn('current_status', $completedStatuses)->count(),
                'available_complaints' => $this->assignmentService->getAvailableComplaintsQuery($technician, true)->count(),
                'completed_jobs' => ServiceVisit::query()
                    ->where('technician_id', $technician->id)
                    ->where('status', ServiceVisitStatus::Completed->value)
                    ->count(),
                'upcoming_jobs_count' => $upcomingVisits->count(),
                'unread_notifications' => $user->unreadNotifications()->count(),
                'average_rating' => $avgRating !== null ? round((float) $avgRating, 2) : null,
            ],
            'tracking_status' => $this->trackingService->getSessionStatus($technician),
            'upcoming_jobs' => AppointmentSummaryResource::collection($upcomingVisits),
        ]);
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'primaryRole',
            'technicianProfile.position',
            'technicianProfile.district',
            'technicianProfile.town',
            'technicianProfile.serviceAreas.district',
            'technicianProfile.serviceAreas.town',
        ]);

        return $this->successResponse(new UserResource($user));
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->profileService->updateProfile($request->user(), $request->validated())
            ->load([
                'primaryRole',
                'technicianProfile.position',
                'technicianProfile.district',
                'technicianProfile.town',
                'technicianProfile.serviceAreas.district',
                'technicianProfile.serviceAreas.town',
            ]);

        return $this->successResponse(new UserResource($user), 'Technician profile updated successfully.');
    }
}
