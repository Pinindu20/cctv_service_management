<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $this->isApprovedTechnician($user);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->isAdmin() || $this->isApprovedTechnician($user) || $customer->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $this->isApprovedTechnician($user);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->isAdmin() || $this->isApprovedTechnician($user) || $customer->user_id === $user->id;
    }

    private function isApprovedTechnician(User $user): bool
    {
        return $user->isTechnician()
            && $user->is_active
            && $user->technicianProfile !== null
            && $user->technicianProfile->isApproved();
    }
}
