<?php

use App\Models\Complaint;
use App\Models\User;
use App\Services\LocationTrackingService;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, $id): bool {
    return $user->is_active && (string) $user->id === (string) $id;
});

Broadcast::channel('technicians.open-jobs', function (User $user): bool {
    return $user->is_active && $user->isTechnician();
});

Broadcast::channel('admin.updates', function (User $user): bool {
    return $user->is_active && $user->isAdmin();
});

Broadcast::channel('technicians.updates', function (User $user): bool {
    return $user->is_active && $user->isTechnician();
});

Broadcast::channel('admin.technician-locations', function (User $user): bool {
    return $user->is_active && $user->isAdmin();
});

Broadcast::channel('customer.complaint.{complaintId}', function (User $user, int $complaintId): bool {
    if (! $user->is_active || ! $user->isCustomer() || $user->customerProfile === null) {
        return false;
    }

    $complaint = Complaint::query()->find($complaintId);
    if (! $complaint || (int) $complaint->customer_id !== (int) $user->customerProfile->id) {
        return false;
    }

    return app(LocationTrackingService::class)->checkComplaintTrackingEligibility($complaint)['eligible'];
});
