<?php

namespace App\Services;

use App\Enums\TechnicianApprovalStatus;
use App\Exceptions\DomainException;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserManagementService
{
    public function activate(User $targetUser, User $actor): User
    {
        $targetUser->forceFill([
            'is_active' => true,
            'deactivated_at' => null,
            'deactivation_reason' => null,
        ])->save();

        Log::channel('security')->info('User account activated.', [
            'target_user_id' => $targetUser->id,
            'actor_id' => $actor->id,
        ]);

        return $targetUser->fresh();
    }

    public function deactivate(User $targetUser, User $actor, ?string $reason = null): User
    {
        if ($targetUser->id === $actor->id) {
            throw new DomainException('You cannot deactivate your own account.', 'CANNOT_DEACTIVATE_SELF', 422);
        }

        DB::transaction(function () use ($targetUser, $reason): void {
            $targetUser->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivation_reason' => $reason,
            ])->save();

            // Revoke API tokens and DB sessions immediately.
            $targetUser->tokens()->delete();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $targetUser->id)
                    ->delete();
            }
        });

        Log::channel('security')->warning('User account deactivated.', [
            'target_user_id' => $targetUser->id,
            'actor_id' => $actor->id,
            'reason' => $reason,
        ]);

        return $targetUser->fresh();
    }

    public function approveTechnician(Technician $technician, User $admin): Technician
    {
        $technician->forceFill([
            'approval_status' => TechnicianApprovalStatus::Approved,
            'approved_by_user_id' => $admin->id,
            'approved_at' => now(),
            'rejection_reason' => null,
        ])->save();

        Log::channel('security')->info('Technician account approved.', [
            'technician_id' => $technician->id,
            'technician_user_id' => $technician->user_id,
            'admin_id' => $admin->id,
        ]);

        return $technician->fresh(['user', 'position', 'district', 'town']);
    }

    public function rejectTechnician(Technician $technician, User $admin, string $reason): Technician
    {
        $technician->forceFill([
            'approval_status' => TechnicianApprovalStatus::Rejected,
            'approved_by_user_id' => $admin->id,
            'approved_at' => null,
            'rejection_reason' => $reason,
        ])->save();

        Log::channel('security')->warning('Technician account rejected.', [
            'technician_id' => $technician->id,
            'technician_user_id' => $technician->user_id,
            'admin_id' => $admin->id,
            'reason' => $reason,
        ]);

        return $technician->fresh(['user', 'position', 'district', 'town']);
    }
}
