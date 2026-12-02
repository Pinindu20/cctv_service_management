<?php

namespace App\Policies;

use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use App\Models\User;

class ComplaintPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->isAdmin() || ($user->isCustomer() && $user->customerProfile !== null)) {
            return true;
        }

        return $this->isApprovedActiveTechnician($user);
    }

    public function view(User $user, Complaint $complaint): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer()) {
            return $user->customerProfile !== null
                && $complaint->customer_id === $user->customerProfile->id;
        }

        if ($this->isApprovedActiveTechnician($user)) {
            $technician = $user->technicianProfile;

            $isAssigned = $complaint->assignments()
                ->where('technician_id', $technician->id)
                ->where('is_active', true)
                ->exists();

            if ($isAssigned) {
                return true;
            }

            return $complaint->is_open_for_acceptance
                && in_array($complaint->current_status?->value, ComplaintStatus::openForAcceptanceStatuses(), true)
                && ! $complaint->activeAssignment()->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || ($user->isCustomer() && $user->customerProfile !== null);
    }

    public function assign(User $user, Complaint $complaint): bool
    {
        return $user->isAdmin();
    }

    public function accept(User $user, Complaint $complaint): bool
    {
        if (! $this->isApprovedActiveTechnician($user)) {
            return false;
        }

        return $complaint->is_open_for_acceptance
            && in_array($complaint->current_status?->value, ComplaintStatus::openForAcceptanceStatuses(), true)
            && ! $complaint->activeAssignment()->exists();
    }

    public function cancel(User $user, Complaint $complaint): bool
    {
        if ($user->isAdmin()) {
            return ! in_array($complaint->current_status, [
                ComplaintStatus::Completed,
                ComplaintStatus::Resolved,
                ComplaintStatus::Closed,
                ComplaintStatus::Cancelled,
            ], true);
        }

        if ($user->isCustomer() && $user->customerProfile !== null) {
            return $complaint->customer_id === $user->customerProfile->id
                && in_array($complaint->current_status?->value, ComplaintStatus::customerCancellableStatuses(), true);
        }

        return false;
    }

    public function reopen(User $user, Complaint $complaint): bool
    {
        $canReopenState = in_array($complaint->current_status, [
            ComplaintStatus::CompletedAwaitingConfirmation,
            ComplaintStatus::Completed,
            ComplaintStatus::Resolved,
            ComplaintStatus::Closed,
            ComplaintStatus::Cancelled,
        ], true);

        if (! $canReopenState) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCustomer()
            && $user->customerProfile !== null
            && $complaint->customer_id === $user->customerProfile->id;
    }

    public function updateStatus(User $user, Complaint $complaint): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer() && $user->customerProfile !== null) {
            return $complaint->customer_id === $user->customerProfile->id
                && $complaint->current_status === ComplaintStatus::CompletedAwaitingConfirmation;
        }

        return $this->isAssignedApprovedTechnician($user, $complaint);
    }

    public function comment(User $user, Complaint $complaint): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer() && $user->customerProfile !== null) {
            return $complaint->customer_id === $user->customerProfile->id;
        }

        return $this->isAssignedApprovedTechnician($user, $complaint);
    }

    public function uploadAttachment(User $user, Complaint $complaint): bool
    {
        if (in_array($complaint->current_status, [ComplaintStatus::Closed, ComplaintStatus::Cancelled], true)) {
            return $user->isAdmin();
        }

        return $this->comment($user, $complaint);
    }

    private function isApprovedActiveTechnician(User $user): bool
    {
        return $user->isTechnician()
            && $user->is_active
            && $user->technicianProfile !== null
            && $user->technicianProfile->isApproved();
    }

    private function isAssignedApprovedTechnician(User $user, Complaint $complaint): bool
    {
        if (! $this->isApprovedActiveTechnician($user)) {
            return false;
        }

        return $complaint->assignments()
            ->where('technician_id', $user->technicianProfile->id)
            ->where('is_active', true)
            ->exists();
    }
}
