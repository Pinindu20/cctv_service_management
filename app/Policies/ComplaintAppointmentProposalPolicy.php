<?php

namespace App\Policies;

use App\Models\ComplaintAppointmentProposal;
use App\Models\User;

class ComplaintAppointmentProposalPolicy
{
    public function view(User $user, ComplaintAppointmentProposal $proposal): bool
    {
        return $user->can('view', $proposal->complaint);
    }

    public function accept(User $user, ComplaintAppointmentProposal $proposal): bool
    {
        return $user->isCustomer()
            && $user->customerProfile !== null
            && (int) $proposal->complaint->customer_id === (int) $user->customerProfile->id
            && $proposal->isPending();
    }

    public function reject(User $user, ComplaintAppointmentProposal $proposal): bool
    {
        return $this->accept($user, $proposal);
    }
}
