<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tracking\EndTrackingSessionRequest;
use App\Http\Requests\Tracking\StartTrackingSessionRequest;
use App\Http\Requests\Tracking\UpdateLocationRequest;
use App\Models\TechnicianLocationSession;
use App\Services\LocationTrackingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationTrackingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly LocationTrackingService $trackingService,
    ) {}

    public function startSession(StartTrackingSessionRequest $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;

        $session = $this->trackingService->startSession(
            $technician,
            $request->user(),
            $request->validated()
        );

        $tz = config('app.timezone', 'Asia/Colombo');

        return $this->createdResponse([
            'id' => $session->id,
            'technician_id' => $session->technician_id,
            'complaint_id' => $session->complaint_id,
            'service_visit_id' => $session->service_visit_id,
            'session_type' => $session->session_type,
            'status' => $session->status,
            'started_at' => $session->started_at?->copy()->timezone($tz)->toIso8601String(),
            'expires_at' => $session->expires_at?->copy()->timezone($tz)->toIso8601String(),
            'recommended_interval_seconds' => (int) config('service_management.tracking.update_interval_seconds', 15),
        ], 'Location tracking session started.');
    }

    public function updateLocation(UpdateLocationRequest $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;

        $result = $this->trackingService->recordUpdate(
            $technician,
            $request->user(),
            $request->validated()
        );

        return $this->successResponse($result, 'Technician location updated.');
    }

    public function endSession(EndTrackingSessionRequest $request, TechnicianLocationSession $session): JsonResponse
    {
        $technician = $request->user()->technicianProfile;

        $ended = $this->trackingService->endSession(
            $session,
            $technician,
            $request->validated()
        );

        $tz = config('app.timezone', 'Asia/Colombo');

        return $this->successResponse([
            'id' => $ended->id,
            'status' => $ended->status,
            'started_at' => $ended->started_at?->copy()->timezone($tz)->toIso8601String(),
            'ended_at' => $ended->ended_at?->copy()->timezone($tz)->toIso8601String(),
        ], 'Location tracking session ended.');
    }

    public function endSessionAuto(EndTrackingSessionRequest $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        $sessionId = $request->input('location_session_id') ?? $request->input('session_id');

        $session = $sessionId !== null
            ? TechnicianLocationSession::query()
                ->where('technician_id', $technician->id)
                ->whereKey($sessionId)
                ->first()
            : TechnicianLocationSession::query()
                ->where('technician_id', $technician->id)
                ->where('status', 'active')
                ->latest('started_at')
                ->first();

        if (! $session) {
            throw new DomainException('No active location tracking session found.', 'SESSION_NOT_FOUND', 404);
        }

        return $this->endSession($request, $session);
    }

    public function status(Request $request): JsonResponse
    {
        $technician = $request->user()->technicianProfile;
        abort_unless($technician !== null, 403);

        return $this->successResponse(
            $this->trackingService->getSessionStatus($technician)
        );
    }
}
