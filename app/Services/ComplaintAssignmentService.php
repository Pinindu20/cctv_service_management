<?php

namespace App\Services;

use App\Enums\ComplaintStatus;
use App\Enums\NotificationEventType;
use App\Exceptions\DomainException;
use App\Http\Controllers\Web\NotificationFeedController;
use App\Models\Complaint;
use App\Models\ComplaintAssignment;
use App\Models\Technician;
use App\Models\User;
use App\Notifications\ComplaintActivityNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ComplaintAssignmentService
{
    public function __construct(
        private readonly ComplaintService $complaintService,
        private readonly NotificationDispatchService $notifier,
    ) {}

    public function assignTechnician(
        Complaint $complaint,
        int $technicianId,
        User $adminUser,
        ?string $notes = null,
        ?string $reassignmentReason = null
    ): ComplaintAssignment {
        return DB::transaction(function () use ($complaint, $technicianId, $adminUser, $notes, $reassignmentReason): ComplaintAssignment {
            /** @var Complaint $lockedComplaint */
            $lockedComplaint = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedComplaint->current_status, [
                ComplaintStatus::Completed,
                ComplaintStatus::Resolved,
                ComplaintStatus::Closed,
                ComplaintStatus::Cancelled,
            ], true)) {
                throw new DomainException(
                    'Cannot assign a technician to a completed, closed, or cancelled complaint.',
                    'ASSIGNMENT_NOT_ALLOWED',
                    422
                );
            }

            /** @var Technician $technician */
            $technician = Technician::query()->with('user')->whereKey($technicianId)->lockForUpdate()->firstOrFail();

            if (! $technician->isApproved() || ! $technician->user?->is_active) {
                throw new DomainException(
                    'Only active and approved technicians can be assigned to complaints.',
                    'INELIGIBLE_TECHNICIAN',
                    422
                );
            }

            $tz = config('app.timezone', 'Asia/Colombo');
            $now = now($tz);

            $currentActive = ComplaintAssignment::query()
                ->where('complaint_id', $lockedComplaint->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($currentActive !== null) {
                if ((int) $currentActive->technician_id === (int) $technician->id) {
                    return $currentActive->load('technician.user');
                }

                $currentActive->update([
                    'is_active' => false,
                    'unassigned_at' => $now,
                    'unassignment_reason' => $reassignmentReason ?: 'Reassigned by '.$adminUser->name,
                ]);
            }

            $assignment = ComplaintAssignment::query()->create([
                'complaint_id' => $lockedComplaint->id,
                'technician_id' => $technician->id,
                'assigned_by_user_id' => $adminUser->id,
                'is_active' => true,
                'assigned_at' => $now,
                'notes' => $notes,
            ]);

            $lockedComplaint->update(['is_open_for_acceptance' => false]);

            if ($lockedComplaint->current_status !== ComplaintStatus::Assigned) {
                $this->complaintService->transitionStatus(
                    $lockedComplaint,
                    ComplaintStatus::Assigned,
                    $adminUser,
                    $currentActive
                        ? "Reassigned to {$technician->user->name}."
                        : "Assigned to {$technician->user->name}."
                );
            } else {
                $this->complaintService->recordStatusHistory(
                    $lockedComplaint,
                    ComplaintStatus::Assigned,
                    ComplaintStatus::Assigned,
                    $adminUser,
                    "Reassigned to {$technician->user->name}.",
                    ['technician_id' => $technician->id]
                );
            }

            $freshComplaint = $lockedComplaint->fresh(['customer.user', 'worksite']);

            if ($technician->user) {
                $this->notifier->sendToUser(
                    $technician->user,
                    NotificationEventType::ComplaintAssigned,
                    "Assigned Complaint: {$freshComplaint->complaint_number}",
                    "You have been assigned to \"{$freshComplaint->title}\" at {$freshComplaint->worksite?->site_name}.",
                    ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number],
                    null,
                    true
                );
            }

            if ($freshComplaint->customer?->user) {
                $this->notifier->sendToUser(
                    $freshComplaint->customer->user,
                    NotificationEventType::TechnicianAssigned,
                    "Technician Assigned: {$freshComplaint->complaint_number}",
                    "{$technician->user->name} has been assigned to handle your service request.",
                    ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number],
                    null,
                    true
                );
            }

            DB::afterCommit(static fn () => NotificationFeedController::broadcastOpenJobsCount());

            return $assignment->load('technician.user');
        });
    }

    public function acceptByTechnician(
        Complaint $complaint,
        Technician $technician,
        User $actor,
        ?string $notes = null
    ): ComplaintAssignment {
        if ((int) $technician->user_id !== (int) $actor->id || ! $actor->is_active || ! $technician->isApproved()) {
            throw new DomainException(
                'Only active and approved technicians may accept complaints.',
                'TECHNICIAN_NOT_APPROVED',
                403
            );
        }

        return DB::transaction(function () use ($complaint, $technician, $actor, $notes): ComplaintAssignment {
            /** @var Complaint $lockedComplaint */
            $lockedComplaint = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            $hasActiveAssignment = ComplaintAssignment::query()
                ->where('complaint_id', $lockedComplaint->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->exists();

            if ($hasActiveAssignment) {
                throw new DomainException(
                    'This complaint has already been accepted or assigned to another technician.',
                    'ALREADY_ASSIGNED',
                    409
                );
            }

            if (
                ! $lockedComplaint->is_open_for_acceptance
                || ! in_array($lockedComplaint->current_status?->value, ComplaintStatus::openForAcceptanceStatuses(), true)
            ) {
                throw new DomainException(
                    'This complaint is not currently open for technician acceptance.',
                    'COMPLAINT_NOT_OPEN',
                    422
                );
            }

            $tz = config('app.timezone', 'Asia/Colombo');
            $now = now($tz);

            $assignment = ComplaintAssignment::query()->create([
                'complaint_id' => $lockedComplaint->id,
                'technician_id' => $technician->id,
                'assigned_by_user_id' => $actor->id,
                'is_active' => true,
                'assigned_at' => $now,
                'notes' => $notes ?: 'Self-accepted by technician.',
            ]);

            $lockedComplaint->update(['is_open_for_acceptance' => false]);

            $this->complaintService->transitionStatus(
                $lockedComplaint,
                ComplaintStatus::Assigned,
                $actor,
                "Accepted by technician {$actor->name}."
            );

            $freshComplaint = $lockedComplaint->fresh(['customer.user', 'worksite']);

            if ($freshComplaint->customer?->user) {
                $this->notifier->sendToUser(
                    $freshComplaint->customer->user,
                    NotificationEventType::TechnicianAssigned,
                    "Technician Assigned: {$freshComplaint->complaint_number}",
                    "{$actor->name} accepted your complaint and is reviewing service scheduling.",
                    ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number],
                    "tech_assigned_accept:{$freshComplaint->id}:{$technician->id}",
                    true
                );
            }

            DB::afterCommit(static fn () => NotificationFeedController::broadcastOpenJobsCount());

            return $assignment->load('technician.user');
        });
    }

    public function getAvailableComplaintsQuery(Technician $technician, bool $onlyServiceAreas = false): Builder
    {
        $query = Complaint::query()
            ->with(['customer.user', 'worksite.district', 'worksite.town', 'category', 'serviceType', 'priority'])
            ->where('is_open_for_acceptance', true)
            ->whereIn('current_status', ComplaintStatus::openForAcceptanceStatuses())
            ->whereDoesntHave('activeAssignment');

        if ($onlyServiceAreas) {
            $areas = $technician->serviceAreas()->get(['district_id', 'town_id']);

            if ($areas->isNotEmpty()) {
                $query->whereHas('worksite', function (Builder $siteQuery) use ($areas): void {
                    $siteQuery->where(function (Builder $orGroup) use ($areas): void {
                        foreach ($areas as $area) {
                            $orGroup->orWhere(function (Builder $match) use ($area): void {
                                $match->where('district_id', $area->district_id);
                                if ($area->town_id !== null) {
                                    $match->where('town_id', $area->town_id);
                                }
                            });
                        }
                    });
                });
            }
        }

        return $query->latest();
    }
}
