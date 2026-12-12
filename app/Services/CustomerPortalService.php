<?php

namespace App\Services;

use App\Enums\ComplaintStatus;
use App\Enums\NotificationEventType;
use App\Enums\ServiceVisitStatus;
use App\Events\UserNotificationStateUpdated;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintFeedback;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;

class CustomerPortalService
{
    public function __construct(
        private readonly NotificationDispatchService $notifier,
    ) {}
    public function getDashboardSummary(User $user, Customer $customer): array
    {
        $worksiteIds = $customer->worksites()->pluck('id');

        return [
            'customer_code' => $customer->customer_code,
            'total_worksites' => $worksiteIds->count(),
            'total_contacts' => $customer->contacts()->count(),
            'total_complaints' => $customer->complaints()->count(),
            'open_complaints' => $customer->complaints()
                ->whereNotIn('current_status', [ComplaintStatus::Completed->value, ComplaintStatus::Resolved->value, ComplaintStatus::Closed->value, ComplaintStatus::Cancelled->value])
                ->count(),
            'upcoming_appointments' => $customer->serviceVisits()
                ->where('service_visits.status', ServiceVisitStatus::Scheduled->value)
                ->where('service_visits.scheduled_start_at', '>=', now())
                ->count(),
            'unread_notifications' => $user->unreadNotifications()->count(),
            'pending_feedback_count' => $customer->complaints()
                ->whereIn('current_status', [ComplaintStatus::Completed->value, ComplaintStatus::Resolved->value, ComplaintStatus::Closed->value])
                ->doesntHave('feedback')
                ->count(),
        ];
    }

    public function submitFeedback(Customer $customer, Complaint $complaint, array $data): ComplaintFeedback
    {
        if ($complaint->customer_id !== $customer->id) {
            throw new DomainException('You may only submit feedback for your own complaints.', 'FORBIDDEN', 403);
        }

        if (! in_array($complaint->current_status, [ComplaintStatus::Completed, ComplaintStatus::Resolved, ComplaintStatus::Closed], true)) {
            throw new DomainException(
                'Feedback can only be submitted once a complaint is completed, resolved, or closed.',
                'COMPLAINT_NOT_RESOLVED',
                422
            );
        }

        if ($complaint->feedback()->exists()) {
            throw new DomainException(
                'Feedback has already been submitted for this complaint.',
                'FEEDBACK_ALREADY_SUBMITTED',
                422
            );
        }

        $feedback = ComplaintFeedback::query()->create([
            'complaint_id' => $complaint->id,
            'customer_id' => $customer->id,
            'rating' => (int) $data['rating'],
            'technician_rating' => isset($data['technician_rating']) ? (int) $data['technician_rating'] : null,
            'service_quality_rating' => isset($data['service_quality_rating']) ? (int) $data['service_quality_rating'] : null,
            'punctuality_rating' => isset($data['punctuality_rating']) ? (int) $data['punctuality_rating'] : null,
            'comments' => $data['comments'] ?? null,
            'submitted_at' => now(config('app.timezone', 'Asia/Colombo')),
        ]);

        $this->notifier->sendToAdmins(
            NotificationEventType::CustomerFeedback,
            "Customer Feedback Received: {$complaint->complaint_number}",
            "{$customer->user?->name} rated overall service {$feedback->rating}/5.",
            ['complaint_id' => $complaint->id, 'complaint_number' => $complaint->complaint_number, 'rating' => $feedback->rating],
            "customer_feedback:{$feedback->id}",
            false
        );

        return $feedback;
    }

    public function markNotificationRead(User $user, string $notificationId): DatabaseNotification
    {
        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        try {
            event(new UserNotificationStateUpdated(
                $user->id,
                'read',
                $user->unreadNotifications()->count(),
                $notification->id,
            ));
        } catch (\Throwable $e) {
            Log::warning('Reverb notification state broadcast failed.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $notification;
    }

    public function markAllNotificationsRead(User $user): int
    {
        $updated = $user->unreadNotifications()->update(['read_at' => now()]);

        try {
            event(new UserNotificationStateUpdated(
                $user->id,
                'read_all',
                0,
                null,
            ));
        } catch (\Throwable $e) {
            Log::warning('Reverb notification state broadcast failed.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $updated;
    }
}
