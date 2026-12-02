<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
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

    public function index(Request $request): JsonResponse
    {
        $filter = $request->string('filter')->toString() ?: 'all';
        $search = $request->string('search')->trim()->toString();

        $technicians = $this->trackingService->getAdminLiveTechnicians($filter, $search);

        return $this->successResponse([
            'technicians' => $technicians,
            'filter' => $filter,
            'counts' => [
                'total' => $technicians->count(),
                'live' => $technicians->where('tracking_status', 'live')->count(),
                'stale' => $technicians->where('is_stale', true)->count(),
            ],
            'channel' => 'private-admin.technician-locations',
            'recommended_poll_seconds' => (int) config('service_management.tracking.update_interval_seconds', 15),
        ]);
    }
}
