<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    use ApiResponse;

    public function __invoke(): JsonResponse
    {
        $dbConnected = true;

        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $dbConnected = false;
        }

        return $this->successResponse([
            'service' => config('app.name'),
            'api_version' => 'v1',
            'timezone' => config('app.timezone'),
            'tracking_timezone' => config('service_management.tracking_storage_timezone', 'UTC'),
            'database_connected' => $dbConnected,
            'timestamp_local' => now()->toIso8601String(),
            'timestamp_utc' => now('UTC')->toIso8601String(),
        ], 'API v1 is operational.');
    }
}
