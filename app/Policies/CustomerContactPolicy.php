<?php

namespace App\Policies;

use App\Models\CustomerContact;
use App\Models\User;

class CustomerContactPolicy
{
    public function view(User $user, CustomerContact $contact): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCustomer()
            && $user->customerProfile !== null
            && $contact->worksite?->customer_id === $user->customerProfile->id;
    }

    public function update(User $user, CustomerContact $contact): bool
    {
        return $this->view($user, $contact);
    }

    public function delete(User $user, CustomerContact $contact): bool
    {
        return $this->view($user, $contact);
    }
}
