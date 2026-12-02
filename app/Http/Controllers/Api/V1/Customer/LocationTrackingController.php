<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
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

    public function show(Request $request, Complaint $complaint): JsonResponse
    {
        $payload = $this->trackingService->getCustomerAssignedTechnicianLocation(
            $request->user(),
            $complaint
        );

        return $this->successResponse($payload);
    }
}
