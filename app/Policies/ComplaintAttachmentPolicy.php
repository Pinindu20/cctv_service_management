<?php

namespace App\Policies;

use App\Enums\ComplaintStatus;
use App\Models\ComplaintAttachment;
use App\Models\User;

class ComplaintAttachmentPolicy
{
    public function view(User $user, ComplaintAttachment $attachment): bool
    {
        return $user->can('view', $attachment->complaint);
    }

    public function download(User $user, ComplaintAttachment $attachment): bool
    {
        return $this->view($user, $attachment);
    }

    public function delete(User $user, ComplaintAttachment $attachment): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $complaint = $attachment->complaint;

        if (in_array($complaint->current_status, [
            ComplaintStatus::Completed,
            ComplaintStatus::Resolved,
            ComplaintStatus::Closed,
            ComplaintStatus::Cancelled,
        ], true)) {
            return false;
        }

        if ($attachment->uploaded_by_user_id !== $user->id) {
            return false;
        }

        return $user->can('view', $complaint);
    }
}
