<?php

namespace App\Enums;

enum ComplaintStatus: string
{
    case Submitted = 'submitted';
    case PendingAssignment = 'pending_assignment';
    case Acknowledged = 'acknowledged';
    case Assigned = 'assigned';
    case AppointmentProposed = 'appointment_proposed';
    case AwaitingCustomerApproval = 'awaiting_customer_approval';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case CompletedAwaitingConfirmation = 'completed_awaiting_confirmation';
    case Completed = 'completed';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case AdminReviewRequired = 'admin_review_required';
    case Reopened = 'reopened';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::PendingAssignment => 'Pending Assignment',
            self::Acknowledged => 'Acknowledged',
            self::Assigned => 'Assigned',
            self::AppointmentProposed => 'Appointment Proposed',
            self::AwaitingCustomerApproval => 'Awaiting Customer Approval',
            self::Scheduled => 'Scheduled',
            self::InProgress => 'In Progress',
            self::CompletedAwaitingConfirmation => 'Completed Awaiting Confirmation',
            self::Completed => 'Completed',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
            self::AdminReviewRequired => 'Admin Review Required',
            self::Reopened => 'Reopened',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Submitted, self::PendingAssignment => 'amber',
            self::Acknowledged, self::Assigned, self::AppointmentProposed, self::AwaitingCustomerApproval => 'info',
            self::Scheduled, self::InProgress => 'brand',
            self::CompletedAwaitingConfirmation => 'amber',
            self::Completed, self::Resolved => 'success',
            self::Closed => 'neutral',
            self::AdminReviewRequired, self::Reopened => 'warning',
            self::Cancelled => 'danger',
        };
    }

    /**
     * Allowed next statuses from the current status.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Submitted => [
                self::PendingAssignment,
                self::Acknowledged,
                self::Assigned,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::PendingAssignment => [
                self::Assigned,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::Acknowledged => [
                self::PendingAssignment,
                self::Assigned,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::Assigned => [
                self::PendingAssignment,
                self::Assigned,
                self::AppointmentProposed,
                self::AwaitingCustomerApproval,
                self::Scheduled,
                self::InProgress,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::AppointmentProposed => [
                self::AwaitingCustomerApproval,
                self::Scheduled,
                self::Assigned,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::AwaitingCustomerApproval => [
                self::Scheduled,
                self::AppointmentProposed,
                self::Assigned,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::Scheduled => [
                self::InProgress,
                self::Assigned,
                self::AppointmentProposed,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::InProgress => [
                self::CompletedAwaitingConfirmation,
                self::Completed,
                self::Resolved,
                self::AdminReviewRequired,
                self::Assigned,
            ],
            self::CompletedAwaitingConfirmation => [
                self::Completed,
                self::Resolved,
                self::Reopened,
                self::AdminReviewRequired,
            ],
            self::Completed => [
                self::Closed,
                self::Reopened,
            ],
            self::Resolved => [
                self::Closed,
                self::Completed,
                self::Reopened,
            ],
            self::Closed => [
                self::Reopened,
            ],
            self::AdminReviewRequired => [
                self::PendingAssignment,
                self::Assigned,
                self::Scheduled,
                self::Cancelled,
                self::Reopened,
            ],
            self::Reopened => [
                self::PendingAssignment,
                self::Assigned,
                self::AppointmentProposed,
                self::AwaitingCustomerApproval,
                self::Scheduled,
                self::AdminReviewRequired,
                self::Cancelled,
            ],
            self::Cancelled => [
                self::Reopened,
            ],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public static function pendingStatuses(): array
    {
        return [
            self::Submitted->value,
            self::PendingAssignment->value,
            self::Acknowledged->value,
            self::Reopened->value,
            self::AdminReviewRequired->value,
        ];
    }

    public static function openForAcceptanceStatuses(): array
    {
        return [
            self::Submitted->value,
            self::PendingAssignment->value,
            self::Acknowledged->value,
            self::Reopened->value,
        ];
    }

    public static function assignedStatuses(): array
    {
        return [
            self::Assigned->value,
            self::AppointmentProposed->value,
            self::AwaitingCustomerApproval->value,
            self::Scheduled->value,
        ];
    }

    public static function completionStatuses(): array
    {
        return [
            self::CompletedAwaitingConfirmation->value,
            self::Completed->value,
            self::Resolved->value,
            self::Closed->value,
        ];
    }

    public static function customerCancellableStatuses(): array
    {
        return [
            self::Submitted->value,
            self::PendingAssignment->value,
            self::Acknowledged->value,
            self::Assigned->value,
            self::AppointmentProposed->value,
            self::AwaitingCustomerApproval->value,
            self::AdminReviewRequired->value,
            self::Reopened->value,
        ];
    }
}
