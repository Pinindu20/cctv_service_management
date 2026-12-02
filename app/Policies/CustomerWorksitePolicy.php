<?php

namespace App\Policies;

use App\Models\CustomerWorksite;
use App\Models\User;

class CustomerWorksitePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isCustomer();
    }

    public function view(User $user, CustomerWorksite $worksite): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCustomer()
            && $user->customerProfile !== null
            && $worksite->customer_id === $user->customerProfile->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || ($user->isCustomer() && $user->customerProfile !== null);
    }

    public function update(User $user, CustomerWorksite $worksite): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCustomer()
            && $user->customerProfile !== null
            && $worksite->customer_id === $user->customerProfile->id;
    }

    public function delete(User $user, CustomerWorksite $worksite): bool
    {
        return $this->update($user, $worksite);
    }

    public function manageContacts(User $user, CustomerWorksite $worksite): bool
    {
        return $this->update($user, $worksite);
    }
}
