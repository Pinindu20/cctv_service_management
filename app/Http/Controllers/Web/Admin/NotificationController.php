<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Technician;
use App\Services\CustomerPortalService;
use App\Services\NotificationDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(
        private readonly CustomerPortalService $portalService,
        private readonly NotificationDispatchService $dispatcher,
    ) {}

    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->latest()->paginate(20);
        $technicians = Technician::query()
            ->approved()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->with('user:id,name')
            ->get();

        return view('admin.notifications.index', compact('notifications', 'technicians'));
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

    public function sendMessage(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'technician_ids' => ['required', 'array', 'min:1'],
            'technician_ids.*' => ['required', 'integer', 'exists:technicians,id'],
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:5', 'max:2000'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $sentCount = $this->dispatcher->sendAdminMessageToTechnicians(
            $request->user(),
            $validated['technician_ids'],
            $validated['subject'],
            $validated['body'],
            (bool) ($validated['send_email'] ?? false)
        );

        $message = "Message dispatched to {$sentCount} technician(s).";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'sent_count' => $sentCount,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }
}
