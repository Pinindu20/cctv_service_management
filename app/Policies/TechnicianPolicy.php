<?php

namespace App\Policies;

use App\Models\Technician;
use App\Models\User;

class TechnicianPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Technician $technician): bool
    {
        return $user->isAdmin() || $technician->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Technician $technician): bool
    {
        return $user->isAdmin() || $technician->user_id === $user->id;
    }

    public function approve(User $user, Technician $technician): bool
    {
        return $user->isAdmin();
    }

    public function reject(User $user, Technician $technician): bool
    {
        return $user->isAdmin();
    }

    public function suspend(User $user, Technician $technician): bool
    {
        return $user->isAdmin();
    }

    public function reactivate(User $user, Technician $technician): bool
    {
        return $user->isAdmin();
    }

    public function manageAvailability(User $user, Technician $technician): bool
    {
        return $user->isAdmin() || $technician->user_id === $user->id;
    }

    public function manageServiceAreas(User $user, Technician $technician): bool
    {
        return $user->isAdmin();
    }

    public function acceptWork(User $user, Technician $technician): bool
    {
        return $technician->user_id === $user->id
            && $user->is_active
            && $technician->isApproved();
    }
}
