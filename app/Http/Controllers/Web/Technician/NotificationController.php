<?php

namespace App\Http\Controllers\Web\Technician;

use App\Http\Controllers\Controller;
use App\Services\CustomerPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(
        private readonly CustomerPortalService $portalService,
    ) {}

    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->latest()->paginate(20);

        return view('technician.notifications.index', compact('notifications'));
    }

    public function markRead(Request $request, string $notificationId): RedirectResponse|JsonResponse
    {
        $this->portalService->markNotificationRead($request->user(), $notificationId);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'id' => $notificationId,
                'unread_count' => $request->user()->unreadNotifications()->count(),
                'message' => 'Notification marked as read.',
            ]);
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): RedirectResponse|JsonResponse
    {
        $this->portalService->markAllNotificationsRead($request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => 0,
                'message' => 'All notifications marked as read.',
            ]);
        }

        return back()->with('success', 'All notifications marked as read.');
    }
}
