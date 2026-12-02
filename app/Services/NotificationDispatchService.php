<?php

namespace App\Services;

use App\Enums\ComplaintStatus;
use App\Enums\NotificationEventType;
use App\Models\Complaint;
use App\Models\DeviceToken;
use App\Models\Technician;
use App\Models\User;
use App\Notifications\SystemAlertNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NotificationDispatchService
{
    public function sendToUser(
        User $user,
        NotificationEventType|string $eventType,
        string $title,
        string $message,
        array $context = [],
        ?string $dedupKey = null,
        bool $sendEmail = false
    ): bool {
        if (! $user->is_active) {
            return false;
        }

        $eventValue = $eventType instanceof NotificationEventType ? $eventType->value : $eventType;

        if ($dedupKey !== null) {
            $inserted = DB::table('notification_dispatches')->insertOrIgnore([
                'user_id' => $user->id,
                'dedup_key' => $dedupKey,
                'event_type' => $eventValue,
                'created_at' => now(config('app.timezone', 'Asia/Colombo')),
            ]);

            if ($inserted === 0) {
                return false;
            }
        }

        $user->notify(new SystemAlertNotification(
            $title,
            $message,
            $eventValue,
            $context,
            $sendEmail
        ));

        return true;
    }

    /**
     * @param  iterable<int, User>  $users
     */
    public function sendToUsers(
        iterable $users,
        NotificationEventType|string $eventType,
        string $title,
        string $message,
        array $context = [],
        ?string $dedupKey = null,
        bool $sendEmail = false
    ): int {
        $sent = 0;
        $uniqueUsers = collect($users)->filter(fn ($u) => $u instanceof User)->unique('id');

        foreach ($uniqueUsers as $user) {
            if ($this->sendToUser($user, $eventType, $title, $message, $context, $dedupKey, $sendEmail)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function sendToAdmins(
        NotificationEventType|string $eventType,
        string $title,
        string $message,
        array $context = [],
        ?string $dedupKey = null,
        bool $sendEmail = false
    ): int {
        $admins = User::role('admin')->where('is_active', true)->get();

        return $this->sendToUsers($admins, $eventType, $title, $message, $context, $dedupKey, $sendEmail);
    }

    /**
     * Notify all active technicians when a complaint is logged or opened for acceptance.
     */
    public function notifyEligibleTechniciansOfOpenComplaint(Complaint $complaint): int
    {
        return $this->notifyAllTechniciansOfComplaint($complaint, true);
    }

    /**
     * Notify every active technician when a customer submits a complaint.
     */
    public function notifyAllTechniciansOfComplaint(Complaint $complaint, ?bool $openForAcceptance = null): int
    {
        $isOpen = $openForAcceptance ?? (bool) $complaint->is_open_for_acceptance;

        $technicians = Technician::query()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->with('user')
            ->get();

        $users = $technicians->pluck('user')->filter();

        if ($isOpen) {
            return $this->sendToUsers(
                $users,
                NotificationEventType::NewComplaintAvailable,
                "New Complaint Available: {$complaint->complaint_number}",
                "Open ticket \"{$complaint->title}\" at {$complaint->worksite?->site_name} is available for acceptance.",
                [
                    'complaint_id' => $complaint->id,
                    'complaint_number' => $complaint->complaint_number,
                    'status' => $complaint->current_status?->value,
                ],
                "new_complaint_available:{$complaint->id}",
                false
            );
        }

        return $this->sendToUsers(
            $users,
            NotificationEventType::NewComplaint,
            "New Complaint Submitted: {$complaint->complaint_number}",
            "{$complaint->customer?->user?->name} logged \"{$complaint->title}\" at {$complaint->worksite?->site_name}.",
            [
                'complaint_id' => $complaint->id,
                'complaint_number' => $complaint->complaint_number,
                'status' => $complaint->current_status?->value,
            ],
            "new_complaint_tech:{$complaint->id}",
            false
        );
    }

    /**
     * @param  array<int, int|string>  $technicianIds
     */
    public function sendAdminMessageToTechnicians(
        User $admin,
        array $technicianIds,
        string $subject,
        string $body,
        bool $sendEmail = false
    ): int {
        $technicians = Technician::query()
            ->with('user')
            ->whereIn('id', $technicianIds)
            ->get();

        return $this->sendToUsers(
            $technicians->pluck('user')->filter(),
            NotificationEventType::AdminMessage,
            trim($subject),
            trim($body),
            [
                'sender_id' => $admin->id,
                'sender_name' => $admin->name,
            ],
            null,
            $sendEmail
        );
    }

    /**
     * Detect overdue open complaints past sla_due_at and notify admins once per complaint.
     */
    public function checkAndNotifySlaBreaches(): int
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);

        $breached = Complaint::query()
            ->with(['priority', 'customer.user'])
            ->whereNotIn('current_status', [
                ComplaintStatus::Completed->value,
                ComplaintStatus::Resolved->value,
                ComplaintStatus::Closed->value,
                ComplaintStatus::Cancelled->value,
            ])
            ->whereNotNull('sla_due_at')
            ->where('sla_due_at', '<', $now)
            ->whereNull('sla_breached_notified_at')
            ->get();

        $alertedCount = 0;

        foreach ($breached as $complaint) {
            $complaint->update(['sla_breached_notified_at' => $now]);

            $this->sendToAdmins(
                NotificationEventType::SlaBreach,
                "SLA Breach Alert: {$complaint->complaint_number}",
                "Complaint \"{$complaint->title}\" ({$complaint->priority?->name} priority) has passed its SLA deadline ({$complaint->sla_due_at?->timezone($tz)->format('d M Y, h:i A')}).",
                [
                    'complaint_id' => $complaint->id,
                    'complaint_number' => $complaint->complaint_number,
                    'status' => $complaint->current_status?->value,
                ],
                "sla_breach:{$complaint->id}",
                true
            );

            $alertedCount++;
        }

        return $alertedCount;
    }

    public function registerDeviceToken(User $user, array $data): DeviceToken
    {
        $now = now(config('app.timezone', 'Asia/Colombo'));

        return DeviceToken::query()->updateOrCreate(
            ['token' => trim((string) $data['token'])],
            [
                'user_id' => $user->id,
                'platform' => $data['platform'] ?? 'android',
                'device_id' => $data['device_id'] ?? null,
                'device_name' => $data['device_name'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'is_active' => true,
                'last_used_at' => $now,
                'invalidated_at' => null,
                'invalidation_reason' => null,
            ]
        );
    }

    public function unregisterDeviceToken(User $user, ?string $token = null, ?int $tokenId = null): int
    {
        return DeviceToken::query()
            ->where('user_id', $user->id)
            ->when($token !== null, fn ($q) => $q->where('token', trim($token)))
            ->when($tokenId !== null, fn ($q) => $q->where('id', $tokenId))
            ->delete();
    }

    /**
     * @return Collection<int, DeviceToken>
     */
    public function listUserDevices(User $user): Collection
    {
        return $user->deviceTokens()->active()->latest('last_used_at')->get();
    }
}
