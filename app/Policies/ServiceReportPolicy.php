<?php

namespace App\Policies;

use App\Models\ServiceReport;
use App\Models\User;

class ServiceReportPolicy
{
    public function view(User $user, ServiceReport $report): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer() && $user->customerProfile !== null) {
            $visit = $report->serviceVisit;

            return $visit !== null
                && (int) $visit->worksite?->customer_id === (int) $user->customerProfile->id;
        }

        if ($user->isTechnician() && $user->is_active && $user->technicianProfile !== null) {
            return (int) $report->technician_id === (int) $user->technicianProfile->id;
        }

        return false;
    }

    public function downloadPdf(User $user, ServiceReport $report): bool
    {
        return $this->view($user, $report);
    }

    public function downloadBillingDocument(User $user, ServiceReport $report): bool
    {
        if ($this->view($user, $report)) {
            return true;
        }

        return $report->hasBillingDocument()
            && $user->isTechnician()
            && $user->is_active
            && $user->technicianProfile !== null
            && $user->technicianProfile->isApproved();
    }

    public function manageBilling(User $user, ServiceReport $report): bool
    {
        if ($user->isAdmin() && $user->is_active) {
            return true;
        }

        return $user->isTechnician()
            && $user->is_active
            && $user->technicianProfile !== null
            && $user->technicianProfile->isApproved()
            && (int) $report->technician_id === (int) $user->technicianProfile->id;
    }
}
