<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Http\Controllers\Controller;
use App\Http\Requests\Technician\SaveWeeklyAvailabilityRequest;
use App\Http\Requests\Technician\StoreSpecialAvailabilityRequest;
use App\Http\Requests\Technician\StoreTechnicianLeaveRequest;
use App\Models\TechnicianLeave;
use App\Models\TechnicianSpecialAvailability;
use App\Services\TechnicianAvailabilityService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvailabilityController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TechnicianAvailabilityService $availabilityService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        $technician->load([
            'availabilities',
            'leaves' => fn ($q) => $q->latest(),
            'specialAvailabilities' => fn ($q) => $q->orderBy('date'),
        ]);

        return $this->successResponse([
            'weekly_schedule' => $technician->availabilities,
            'leaves' => $technician->leaves,
            'special_availabilities' => $technician->specialAvailabilities,
        ]);
    }

    public function saveWeekly(SaveWeeklyAvailabilityRequest $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        $this->authorize('manageAvailability', $technician);

        $schedule = $this->availabilityService->saveWeeklySchedule($technician, $request->validated('days'));

        return $this->successResponse($schedule, 'Weekly availability updated.');
    }

    public function storeLeave(StoreTechnicianLeaveRequest $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        $this->authorize('manageAvailability', $technician);

        $leave = $this->availabilityService->requestLeave($technician, $request->validated());

        return $this->createdResponse($leave, 'Leave request submitted.');
    }

    public function cancelLeave(Request $request, TechnicianLeave $leave): JsonResponse
    {
        abort_unless($leave->technician_id === $request->user()->technicianProfile?->id, 403);

        return $this->successResponse(
            $this->availabilityService->cancelLeave($leave),
            'Leave cancelled.'
        );
    }

    public function storeSpecial(StoreSpecialAvailabilityRequest $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        $this->authorize('manageAvailability', $technician);

        $special = $this->availabilityService->saveSpecialAvailability($technician, $request->validated());

        return $this->createdResponse($special, 'Special availability saved.');
    }

    public function destroySpecial(Request $request, TechnicianSpecialAvailability $special): JsonResponse
    {
        abort_unless($special->technician_id === $request->user()->technicianProfile?->id, 403);

        $this->availabilityService->deleteSpecialAvailability($special);

        return $this->successResponse(null, 'Special availability removed.');
    }
}
