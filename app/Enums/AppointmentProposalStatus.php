<?php

namespace App\Enums;

enum AppointmentProposalStatus: string
{
    case PendingCustomerApproval = 'pending_customer_approval';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingCustomerApproval => 'Pending Customer Approval',
            self::Accepted => 'Accepted',
            self::Rejected => 'Reschedule Requested',
            self::Superseded => 'Superseded by Admin',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::PendingCustomerApproval => 'amber',
            self::Accepted => 'success',
            self::Rejected => 'danger',
            self::Superseded => 'warning',
            self::Cancelled => 'neutral',
        };
    }
}
