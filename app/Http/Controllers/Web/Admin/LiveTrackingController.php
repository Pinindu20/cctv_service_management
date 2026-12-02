<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\LocationTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LiveTrackingController extends Controller
{
    public function __construct(
        private readonly LocationTrackingService $trackingService,
    ) {}

    public function index(Request $request): View
    {
        $filter = $request->string('filter')->toString() ?: 'all';
        $search = $request->string('search')->trim()->toString();
        $technicians = $this->trackingService->getAdminLiveTechnicians($filter, $search);

        return view('admin.tracking.index', [
            'technicians' => $technicians,
            'filter' => $filter,
            'search' => $search,
            'pollSeconds' => (int) config('service_management.tracking.update_interval_seconds', 15),
            'staleThresholdMinutes' => (int) config('service_management.tracking.stale_threshold_minutes', 10),
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $filter = $request->string('filter')->toString() ?: 'all';
        $search = $request->string('search')->trim()->toString();

        return response()->json([
            'technicians' => $this->trackingService->getAdminLiveTechnicians($filter, $search),
            'refreshed_at' => now(config('app.timezone', 'Asia/Colombo'))->format('d M Y, h:i:s A'),
        ]);
    }
}
