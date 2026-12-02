<?php

namespace App\Services;

use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Enums\UserRole;
use App\Models\ComplaintFeedback;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class AdminTechnicianService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly StorageService $storageService,
        private readonly UserManagementService $userManagementService,
    ) {}

    public function createTechnician(array $data, ?UploadedFile $avatar = null, ?User $admin = null): Technician
    {
        $avatarMeta = $avatar ? $this->storageService->storePublic($avatar, 'avatars') : null;

        return DB::transaction(function () use ($data, $avatarMeta, $admin): Technician {
            $role = Role::query()->firstOrCreate([
                'name' => UserRole::Technician->value,
                'guard_name' => 'web',
            ]);

            $markVerified = (bool) ($data['mark_email_verified'] ?? true);
            $autoApprove = (bool) ($data['approve_immediately'] ?? true);

            $user = User::query()->create([
                'primary_role_id' => $role->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'avatar_path' => $avatarMeta['file_path'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'email_verified_at' => $markVerified ? now() : null,
            ]);

            $user->syncRoles([$role]);

            return Technician::query()->create([
                'user_id' => $user->id,
                'position_id' => (int) $data['position_id'],
                'district_id' => (int) $data['district_id'],
                'town_id' => (int) $data['town_id'],
                'employee_code' => $this->codeGenerator->nextTechnicianCode(),
                'nic' => strtoupper(trim($data['nic'])),
                'address' => $data['address'],
                'registration_number' => $data['registration_number'] ?? null,
                'approval_status' => $autoApprove ? TechnicianApprovalStatus::Approved : TechnicianApprovalStatus::Pending,
                'approved_by_user_id' => $autoApprove ? $admin?->id : null,
                'approved_at' => $autoApprove ? now() : null,
                'duty_status' => TechnicianDutyStatus::OffDuty,
                'is_available_for_dispatch' => true,
            ])->load(['user', 'position', 'district', 'town']);
        });
    }

    public function updateTechnician(Technician $technician, array $data, ?UploadedFile $avatar = null): Technician
    {
        $newAvatarMeta = $avatar ? $this->storageService->storePublic($avatar, 'avatars') : null;
        $oldAvatarPath = $technician->user->avatar_path;

        DB::transaction(function () use ($technician, $data, $newAvatarMeta): void {
            $user = $technician->user;
            $emailChanged = array_key_exists('email', $data) && $data['email'] !== $user->email;

            $user->fill([
                'name' => $data['name'] ?? $user->name,
                'email' => $data['email'] ?? $user->email,
                'phone' => $data['phone'] ?? $user->phone,
            ]);

            if ($newAvatarMeta) {
                $user->avatar_path = $newAvatarMeta['file_path'];
            }

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();

            $technician->update([
                'position_id' => (int) ($data['position_id'] ?? $technician->position_id),
                'district_id' => (int) ($data['district_id'] ?? $technician->district_id),
                'town_id' => (int) ($data['town_id'] ?? $technician->town_id),
                'nic' => isset($data['nic']) ? strtoupper(trim($data['nic'])) : $technician->nic,
                'address' => $data['address'] ?? $technician->address,
                'registration_number' => array_key_exists('registration_number', $data) ? $data['registration_number'] : $technician->registration_number,
                'is_available_for_dispatch' => (bool) ($data['is_available_for_dispatch'] ?? $technician->is_available_for_dispatch),
            ]);
        });

        if ($newAvatarMeta && $oldAvatarPath) {
            $this->storageService->delete($this->storageService->publicDisk(), $oldAvatarPath);
        }

        return $technician->fresh(['user', 'position', 'district', 'town']);
    }

    public function suspendTechnician(Technician $technician, User $admin, ?string $reason = null): Technician
    {
        DB::transaction(function () use ($technician, $admin, $reason): void {
            $this->userManagementService->deactivate($technician->user, $admin, $reason);

            $technician->update([
                'is_available_for_dispatch' => false,
                'duty_status' => TechnicianDutyStatus::OffDuty,
            ]);
        });

        return $technician->fresh(['user', 'position', 'district', 'town']);
    }

    public function reactivateTechnician(Technician $technician, User $admin): Technician
    {
        DB::transaction(function () use ($technician, $admin): void {
            $this->userManagementService->activate($technician->user, $admin);

            $technician->update([
                'is_available_for_dispatch' => true,
            ]);
        });

        return $technician->fresh(['user', 'position', 'district', 'town']);
    }

    public function getPerformanceStatistics(Technician $technician): array
    {
        $assignedComplaintIds = $technician->complaintAssignments()->pluck('complaint_id')->unique();

        $activeAssignedComplaints = $technician->complaintAssignments()
            ->where('is_active', true)
            ->count();

        $totalVisits = $technician->serviceVisits()->count();
        $completedJobs = $technician->serviceVisits()
            ->where('status', ServiceVisitStatus::Completed->value)
            ->count();
        $inProgressJobs = $technician->serviceVisits()
            ->whereIn('status', ServiceVisitStatus::activeJobStatuses())
            ->count();
        $scheduledVisits = $technician->serviceVisits()
            ->where('status', ServiceVisitStatus::Scheduled->value)
            ->count();

        $reportsSubmitted = $technician->serviceReports()->count();

        $avgRating = $assignedComplaintIds->isEmpty()
            ? null
            : ComplaintFeedback::query()
                ->whereIn('complaint_id', $assignedComplaintIds)
                ->avg('technician_rating');

        return [
            'active_assigned_complaints' => $activeAssignedComplaints,
            'total_assigned_complaints' => $assignedComplaintIds->count(),
            'scheduled_visits' => $scheduledVisits,
            'in_progress_jobs' => $inProgressJobs,
            'completed_jobs' => $completedJobs,
            'total_visits' => $totalVisits,
            'reports_submitted' => $reportsSubmitted,
            'average_rating' => $avgRating !== null ? round((float) $avgRating, 1) : null,
        ];
    }
}
