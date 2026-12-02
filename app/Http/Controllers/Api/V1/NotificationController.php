<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NotificationResource;
use App\Services\CustomerPortalService;
use App\Services\NotificationDispatchService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CustomerPortalService $portalService,
        private readonly NotificationDispatchService $dispatcher,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $unreadOnly = $request->boolean('unread_only');

        $notifications = $request->user()
            ->notifications()
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->latest()
            ->paginate(20);

        return $this->paginatedResponse(NotificationResource::collection($notifications));
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return $this->successResponse([
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = $this->portalService->markNotificationRead($request->user(), $id);

        return $this->successResponse(new NotificationResource($notification), 'Notification marked as read.');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $this->portalService->markAllNotificationsRead($request->user());

        return $this->successResponse(['marked_count' => $updated], 'All notifications marked as read.');
    }

    public function devices(Request $request): JsonResponse
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        $devices = $this->dispatcher->listUserDevices($request->user())->map(fn ($d) => [
            'id' => $d->id,
            'platform' => $d->platform,
            'device_id' => $d->device_id,
            'device_name' => $d->device_name,
            'app_version' => $d->app_version,
            'is_active' => (bool) $d->is_active,
            'last_used_at' => $d->last_used_at?->copy()->timezone($tz)->toIso8601String(),
        ]);

        return $this->successResponse($devices);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:10', 'max:512'],
            'platform' => ['required', 'string', Rule::in(['android', 'ios', 'web'])],
            'device_id' => ['nullable', 'string', 'max:120'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:40'],
        ]);

        $device = $this->dispatcher->registerDeviceToken($request->user(), $validated);

        return $this->createdResponse([
            'id' => $device->id,
            'platform' => $device->platform,
            'device_id' => $device->device_id,
            'device_name' => $device->device_name,
            'is_active' => (bool) $device->is_active,
        ], 'Device token registered successfully.');
    }

    public function unregisterDevice(Request $request, ?int $tokenId = null): JsonResponse
    {
        $validated = $request->validate([
            'token' => [Rule::requiredIf($tokenId === null), 'nullable', 'string'],
        ]);

        $removed = $this->dispatcher->unregisterDeviceToken(
            $request->user(),
            $validated['token'] ?? null,
            $tokenId
        );

        return $this->successResponse(['removed_count' => $removed], 'Device token unregistered.');
    }
}
