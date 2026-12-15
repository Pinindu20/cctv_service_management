<?php

namespace App\Http\Controllers\Web;

use App\Enums\ComplaintStatus;
use App\Events\TechnicianOpenJobsUpdated;
use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\User;
use App\Services\CustomerPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;

class NotificationFeedController extends Controller
{
    public function __construct(
        private readonly CustomerPortalService $portalService,
    ) {}

    /**
     * Format a single database notification into the frontend payload shape.
     *
     * @return array<string, mixed>
     */
    public static function formatNotification(User $user, DatabaseNotification $notification): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => $notification->id,
            'title' => (string) ($data['title'] ?? class_basename($notification->type)),
            'message' => (string) ($data['message'] ?? ''),
            'event_type' => $data['event_type'] ?? null,
            'complaint_id' => isset($data['complaint_id']) ? (int) $data['complaint_id'] : null,
            'complaint_number' => $data['complaint_number'] ?? null,
            'service_visit_id' => isset($data['service_visit_id']) ? (int) $data['service_visit_id'] : null,
            'service_report_id' => isset($data['service_report_id']) ? (int) $data['service_report_id'] : null,
            'is_unread' => $notification->read_at === null,
            'created_at_human' => $notification->created_at?->diffForHumans() ?? '',
            'created_at_formatted' => $notification->created_at?->timezone($tz)->format('d M Y, h:i A') ?? '',
            'read_url' => route('notifications.ajax.read', $notification->id),
            'target_url' => self::resolveTargetUrlForUser($user, $data),
        ];
    }

    /**
     * Fetch the latest formatted notifications for initial server-side hydration.
     *
     * @return list<array<string, mixed>>
     */
    public static function recentForUser(User $user, int $limit = 15): array
    {
        return $user->notifications()
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => self::formatNotification($user, $notification))
            ->values()
            ->all();
    }

    public static function openJobsCount(): int
    {
        return Complaint::query()
            ->where('is_open_for_acceptance', true)
            ->whereIn('current_status', ComplaintStatus::openForAcceptanceStatuses())
            ->whereDoesntHave('activeAssignment')
            ->count();
    }

    public static function openJobsCountForUser(User $user): ?int
    {
        return $user->isTechnician() ? self::openJobsCount() : null;
    }

    public static function broadcastOpenJobsCount(): void
    {
        try {
            event(new TechnicianOpenJobsUpdated(self::openJobsCount()));
        } catch (\Throwable $e) {
            Log::warning('Reverb open-jobs broadcast failed.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        $this->portalService->markNotificationRead($request->user(), $notificationId);

        return response()->json([
            'ok' => true,
            'id' => $notificationId,
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'message' => 'Notification marked as read.',
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $this->portalService->markAllNotificationsRead($request->user());

        return response()->json([
            'ok' => true,
            'unread_count' => 0,
            'message' => 'All notifications marked as read.',
        ]);
    }

    /**
     * Resolve the destination URL for a notification payload based on the viewer's role and permissions.
     *
     * @param  array<string, mixed>  $data
     */
    public static function resolveTargetUrlForUser(User $user, array $data): ?string
    {
        if (! empty($data['service_report_id']) && $user->isAdmin()) {
            return route('admin.reports.show', (int) $data['service_report_id']);
        }

        if (! empty($data['technician_id']) && $user->isAdmin()) {
            return route('admin.technicians.show', (int) $data['technician_id']);
        }

        if (! empty($data['visit_id']) || ! empty($data['service_visit_id'])) {
            $visitId = (int) ($data['visit_id'] ?? $data['service_visit_id']);
            if ($user->isTechnician() && $user->isApprovedTechnician()) {
                return route('technician.visits.show', $visitId);
            }
            if ($user->isCustomer()) {
                return ! empty($data['complaint_id'])
                    ? route('customer.complaints.show', (int) $data['complaint_id'])
                    : route('customer.appointments.index');
            }
            if ($user->isAdmin()) {
                return ! empty($data['complaint_id'])
                    ? route('admin.complaints.show', (int) $data['complaint_id'])
                    : route('admin.appointments.index');
            }
        }

        if (! empty($data['complaint_id'])) {
            $complaintId = (int) $data['complaint_id'];
            if ($user->isAdmin()) {
                return route('admin.complaints.show', $complaintId);
            }
            if ($user->isCustomer()) {
                return route('customer.complaints.show', $complaintId);
            }
            if ($user->isTechnician()) {
                if ($user->isApprovedTechnician()) {
                    $complaint = Complaint::query()->find($complaintId);
                    if ($complaint && $user->can('view', $complaint)) {
                        return route('technician.complaints.show', $complaint);
                    }
                }

                return route('technician.complaints.index');
            }
        }

        if (($data['event_type'] ?? null) === 'admin_message') {
            return route('technician.notifications.index');
        }

        return null;
    }
}
