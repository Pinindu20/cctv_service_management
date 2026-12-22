<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $authUser): bool
    {
        return $authUser->isAdmin();
    }

    public function view(User $authUser, User $targetUser): bool
    {
        return $authUser->isAdmin() || $authUser->id === $targetUser->id;
    }

    public function update(User $authUser, User $targetUser): bool
    {
        return $authUser->isAdmin() || $authUser->id === $targetUser->id;
    }

    public function toggleActivation(User $authUser, User $targetUser): bool
    {
        if ($authUser->id === $targetUser->id || ! $authUser->is_active) {
            return false;
        }

        if ($authUser->isAdmin()) {
            return true;
        }

        return $targetUser->isCustomer()
            && $authUser->isTechnician()
            && $authUser->technicianProfile !== null
            && $authUser->technicianProfile->isApproved();
    }
}
