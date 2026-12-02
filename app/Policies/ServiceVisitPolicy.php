<?php

namespace App\Policies;

use App\Models\ServiceVisit;
use App\Models\User;

class ServiceVisitPolicy
{
    public function view(User $user, ServiceVisit $visit): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isCustomer() && $user->customerProfile !== null) {
            return (int) $visit->worksite?->customer_id === (int) $user->customerProfile->id;
        }

        return $this->execute($user, $visit);
    }

    public function execute(User $user, ServiceVisit $visit): bool
    {
        return $user->isTechnician()
            && $user->is_active
            && $user->technicianProfile !== null
            && $user->technicianProfile->isApproved()
            && (int) $visit->technician_id === (int) $user->technicianProfile->id;
    }
}
