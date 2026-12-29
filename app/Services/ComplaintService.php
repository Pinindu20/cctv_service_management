<?php

namespace App\Services;

use App\Enums\ComplaintStatus;
use App\Enums\NotificationEventType;
use App\Exceptions\DomainException;
use App\Http\Controllers\Web\NotificationFeedController;
use App\Models\Complaint;
use App\Models\ComplaintComment;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use App\Models\ComplaintStatusHistory;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\CustomerWorksite;
use App\Models\User;
use App\Notifications\ComplaintActivityNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ComplaintService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly ComplaintAttachmentService $attachmentService,
        private readonly NotificationDispatchService $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $uploadedFiles
     */
    public function createComplaint(User $actor, array $data, array $uploadedFiles = []): Complaint
    {
        return DB::transaction(function () use ($actor, $data, $uploadedFiles): Complaint {
            $customer = $this->resolveCustomer($actor, $data);
            $worksite = CustomerWorksite::query()->findOrFail($data['worksite_id']);

            if ((int) $worksite->customer_id !== (int) $customer->id) {
                throw new DomainException(
                    'Selected worksite does not belong to the specified customer.',
                    'INVALID_WORKSITE',
                    422
                );
            }

            $serviceType = ComplaintServiceType::query()->findOrFail($data['service_type_id']);

            if ((int) $serviceType->category_id !== (int) $data['category_id']) {
                throw new DomainException(
                    'Selected service type does not belong to the chosen complaint category.',
                    'INVALID_SERVICE_TYPE',
                    422
                );
            }

            if (! empty($data['asset_id'])) {
                $asset = CustomerAsset::query()->findOrFail($data['asset_id']);
                if ((int) $asset->worksite_id !== (int) $worksite->id) {
                    throw new DomainException(
                        'Selected equipment does not belong to the chosen worksite.',
                        'INVALID_ASSET',
                        422
                    );
                }
            }

            $priority = ! empty($data['priority_id'])
                ? ComplaintPriority::query()->findOrFail($data['priority_id'])
                : (ComplaintPriority::defaultNormal() ?? ComplaintPriority::query()->orderBy('severity_rank')->firstOrFail());
            $tz = config('app.timezone', 'Asia/Colombo');
            $now = now($tz);
            $slaHours = (int) ($priority->sla_resolution_hours ?: $serviceType->default_sla_hours ?: 24);
            $isOpenForAcceptance = (bool) ($data['is_open_for_acceptance'] ?? true);
            $trimmedDescription = isset($data['description']) ? trim((string) $data['description']) : '';

            $complaint = Complaint::query()->create([
                'complaint_number' => $this->codeGenerator->nextComplaintCode(),
                'customer_id' => $customer->id,
                'worksite_id' => $worksite->id,
                'asset_id' => $data['asset_id'] ?? null,
                'category_id' => (int) $data['category_id'],
                'service_type_id' => $serviceType->id,
                'priority_id' => $priority->id,
                'reported_by_user_id' => $actor->id,
                'source_channel' => $data['source_channel'] ?? 'web_portal',
                'title' => trim((string) $data['title']),
                'description' => $trimmedDescription !== '' ? $trimmedDescription : null,
                'current_status' => ComplaintStatus::Submitted,
                'is_open_for_acceptance' => $isOpenForAcceptance,
                'sla_due_at' => $now->copy()->addHours($slaHours),
            ]);

            $this->recordStatusHistory(
                $complaint,
                null,
                ComplaintStatus::Submitted,
                $actor,
                'Complaint created via '.($data['source_channel'] ?? 'web_portal'),
                ['priority' => $priority->name]
            );

            if ($isOpenForAcceptance) {
                $complaint->update(['current_status' => ComplaintStatus::PendingAssignment]);
                $this->recordStatusHistory(
                    $complaint,
                    ComplaintStatus::Submitted,
                    ComplaintStatus::PendingAssignment,
                    $actor,
                    'Complaint opened for technician assignment / acceptance.'
                );
            }

            if ($uploadedFiles !== []) {
                $this->attachmentService->storeMany($complaint, $actor, $uploadedFiles);
            }

            $freshCreated = $complaint->fresh(['customer.user', 'worksite', 'category', 'priority']);

            if ($freshCreated->customer?->user) {
                $this->notifier->sendToUser(
                    $freshCreated->customer->user,
                    NotificationEventType::ComplaintSubmitted,
                    "Complaint Submitted: {$freshCreated->complaint_number}",
                    "Your complaint \"{$freshCreated->title}\" has been logged ({$priority->name} priority).",
                    ['complaint_id' => $freshCreated->id, 'complaint_number' => $freshCreated->complaint_number],
                    "complaint_submitted:{$freshCreated->id}",
                    true
                );
            }

            $this->notifier->sendToAdmins(
                NotificationEventType::NewComplaint,
                "New Complaint: {$freshCreated->complaint_number}",
                "{$customer->user?->name} logged \"{$freshCreated->title}\" ({$priority->name}).",
                ['complaint_id' => $freshCreated->id, 'complaint_number' => $freshCreated->complaint_number],
                "new_complaint:{$freshCreated->id}",
                false
            );

            if (strtolower((string) $priority->code) === 'urgent') {
                $this->notifier->sendToAdmins(
                    NotificationEventType::UrgentComplaint,
                    "URGENT Complaint: {$freshCreated->complaint_number}",
                    "Urgent priority ticket \"{$freshCreated->title}\" at {$freshCreated->worksite?->site_name} requires immediate attention.",
                    ['complaint_id' => $freshCreated->id, 'complaint_number' => $freshCreated->complaint_number],
                    "urgent_complaint:{$freshCreated->id}",
                    true
                );
            }

            $this->notifier->notifyAllTechniciansOfComplaint($freshCreated, $isOpenForAcceptance);

            DB::afterCommit(static fn () => NotificationFeedController::broadcastOpenJobsCount());

            return $complaint->fresh([
                'customer.user',
                'worksite.district',
                'worksite.town',
                'asset',
                'category',
                'serviceType',
                'priority',
                'attachments',
                'statusHistories.changedBy',
            ]);
        });
    }

    public function transitionStatus(
        Complaint $complaint,
        ComplaintStatus $toStatus,
        User $actor,
        ?string $reason = null,
        array $metadata = []
    ): Complaint {
        return DB::transaction(function () use ($complaint, $toStatus, $actor, $reason, $metadata): Complaint {
            /** @var Complaint $locked */
            $locked = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            $fromStatus = $locked->current_status;

            if (! $fromStatus instanceof ComplaintStatus) {
                throw new DomainException('Complaint is in an unknown status state.', 'INVALID_STATUS', 422);
            }

            if ($fromStatus === $toStatus) {
                return $locked;
            }

            if (! $fromStatus->canTransitionTo($toStatus)) {
                throw new DomainException(
                    "Invalid status transition from {$fromStatus->label()} to {$toStatus->label()}.",
                    'INVALID_STATUS_TRANSITION',
                    422
                );
            }

            $tz = config('app.timezone', 'Asia/Colombo');
            $now = now($tz);

            $updates = [
                'current_status' => $toStatus,
            ];

            if (! in_array($toStatus->value, ComplaintStatus::openForAcceptanceStatuses(), true)) {
                $updates['is_open_for_acceptance'] = false;
            }

            if ($toStatus === ComplaintStatus::Acknowledged && $locked->acknowledged_at === null) {
                $updates['acknowledged_at'] = $now;
            }

            if (in_array($toStatus, [ComplaintStatus::Completed, ComplaintStatus::Resolved], true)) {
                $updates['completed_at'] = $locked->completed_at ?? $now;
                $updates['resolved_at'] = $locked->resolved_at ?? $now;
            }

            if ($toStatus === ComplaintStatus::Closed) {
                $updates['closed_at'] = $now;
            }

            if ($toStatus === ComplaintStatus::Reopened) {
                $updates['reopened_at'] = $now;
            }

            if ($toStatus === ComplaintStatus::Cancelled) {
                $updates['cancelled_at'] = $now;
                $updates['cancellation_reason'] = $reason;
                $updates['cancelled_by_user_id'] = $actor->id;
            }

            $locked->update($updates);

            $this->recordStatusHistory($locked, $fromStatus, $toStatus, $actor, $reason, $metadata);

            $fresh = $locked->fresh(['customer.user', 'activeAssignment.technician.user']);
            $this->notifyStakeholdersOnStatusChange($fresh, $fromStatus, $toStatus, $actor);

            return $fresh;
        });
    }

    public function cancelComplaint(Complaint $complaint, User $actor, string $reason): Complaint
    {
        return DB::transaction(function () use ($complaint, $actor, $reason): Complaint {
            /** @var Complaint $locked */
            $locked = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            if ($actor->isCustomer() && ! in_array($locked->current_status?->value, ComplaintStatus::customerCancellableStatuses(), true)) {
                throw new DomainException(
                    'This complaint cannot be cancelled once work has started or completed.',
                    'CANCELLATION_NOT_ALLOWED',
                    422
                );
            }

            $activeAssignment = $locked->activeAssignment()->with('technician.user')->lockForUpdate()->first();
            $assignedTechUser = $activeAssignment?->technician?->user;

            if ($activeAssignment !== null) {
                $activeAssignment->update([
                    'is_active' => false,
                    'unassigned_at' => now(config('app.timezone', 'Asia/Colombo')),
                    'unassignment_reason' => 'Complaint cancelled: '.$reason,
                ]);
            }

            $cancelled = $this->transitionStatus($locked, ComplaintStatus::Cancelled, $actor, $reason);

            if ($assignedTechUser && $assignedTechUser->id !== $actor->id) {
                $this->notifier->sendToUser(
                    $assignedTechUser,
                    NotificationEventType::JobCancelled,
                    "Job Cancelled: {$cancelled->complaint_number}",
                    "Complaint \"{$cancelled->title}\" was cancelled ({$reason}).",
                    ['complaint_id' => $cancelled->id, 'complaint_number' => $cancelled->complaint_number],
                    "job_cancelled:complaint:{$cancelled->id}:tech:{$assignedTechUser->id}",
                    true
                );
            }

            return $cancelled;
        });
    }

    public function reopenComplaint(Complaint $complaint, User $actor, string $reason, bool $openForAcceptance = false): Complaint
    {
        return DB::transaction(function () use ($complaint, $actor, $reason, $openForAcceptance): Complaint {
            $updated = $this->transitionStatus($complaint, ComplaintStatus::Reopened, $actor, $reason);

            if ($openForAcceptance && ! $updated->activeAssignment()->exists()) {
                $updated->update(['is_open_for_acceptance' => true]);
            }

            return $updated->fresh();
        });
    }

    public function updatePriority(Complaint $complaint, int $priorityId, User $actor): Complaint
    {
        return DB::transaction(function () use ($complaint, $priorityId, $actor): Complaint {
            /** @var Complaint $locked */
            $locked = Complaint::query()->with('priority')->whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            $newPriority = ComplaintPriority::query()->findOrFail($priorityId);
            $oldName = $locked->priority?->name ?? 'None';

            if ((int) $locked->priority_id === (int) $newPriority->id) {
                return $locked;
            }

            $baseTime = $locked->created_at?->copy()->timezone(config('app.timezone', 'Asia/Colombo'))
                ?? now(config('app.timezone', 'Asia/Colombo'));

            $locked->update([
                'priority_id' => $newPriority->id,
                'sla_due_at' => $baseTime->addHours((int) $newPriority->sla_resolution_hours),
            ]);

            ComplaintStatusHistory::query()->create([
                'complaint_id' => $locked->id,
                'from_status' => $locked->current_status?->value,
                'to_status' => $locked->current_status?->value,
                'changed_by_user_id' => $actor->id,
                'reason' => "Priority updated from {$oldName} to {$newPriority->name}.",
                'metadata' => [
                    'action' => 'priority_changed',
                    'from_priority' => $oldName,
                    'to_priority' => $newPriority->name,
                ],
                'created_at' => now(config('app.timezone', 'Asia/Colombo')),
            ]);

            if (strtolower((string) $newPriority->code) === 'urgent') {
                $this->notifier->sendToAdmins(
                    NotificationEventType::UrgentComplaint,
                    "Escalated to URGENT: {$locked->complaint_number}",
                    "Complaint \"{$locked->title}\" priority was upgraded to Urgent by {$actor->name}.",
                    ['complaint_id' => $locked->id, 'complaint_number' => $locked->complaint_number],
                    "urgent_complaint:{$locked->id}",
                    true
                );
            }

            return $locked->fresh(['priority']);
        });
    }

    public function toggleOpenForAcceptance(Complaint $complaint, bool $open, User $actor): Complaint
    {
        return DB::transaction(function () use ($complaint, $open, $actor): Complaint {
            /** @var Complaint $locked */
            $locked = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            if ($open && $locked->activeAssignment()->exists()) {
                throw new DomainException(
                    'Cannot open for technician self-acceptance while a technician is actively assigned.',
                    'COMPLAINT_ALREADY_ASSIGNED',
                    422
                );
            }

            if ($open && ! in_array($locked->current_status?->value, ComplaintStatus::openForAcceptanceStatuses(), true)) {
                throw new DomainException(
                    'Complaint status does not allow technician self-acceptance.',
                    'INVALID_STATE_FOR_ACCEPTANCE',
                    422
                );
            }

            $locked->update(['is_open_for_acceptance' => $open]);

            if ($open && $locked->current_status === ComplaintStatus::Submitted) {
                $updated = $this->transitionStatus(
                    $locked,
                    ComplaintStatus::PendingAssignment,
                    $actor,
                    'Opened for technician self-acceptance.'
                );
                $this->notifier->notifyEligibleTechniciansOfOpenComplaint($updated->fresh(['worksite']));
                DB::afterCommit(static fn () => NotificationFeedController::broadcastOpenJobsCount());

                return $updated;
            }

            $fresh = $locked->fresh(['worksite']);
            if ($open) {
                $this->notifier->notifyEligibleTechniciansOfOpenComplaint($fresh);
            }

            DB::afterCommit(static fn () => NotificationFeedController::broadcastOpenJobsCount());

            return $fresh;
        });
    }

    public function addComment(Complaint $complaint, User $actor, string $body, bool $isInternal = false): ComplaintComment
    {
        $internalFlag = $actor->isCustomer() ? false : $isInternal;

        $comment = ComplaintComment::query()->create([
            'complaint_id' => $complaint->id,
            'user_id' => $actor->id,
            'body' => trim($body),
            'is_internal' => $internalFlag,
        ]);

        if (! $internalFlag && $actor->id !== $complaint->customer?->user_id && $complaint->customer?->user) {
            $this->notifier->sendToUser(
                $complaint->customer->user,
                NotificationEventType::ComplaintComment,
                "New Comment on {$complaint->complaint_number}",
                "{$actor->name}: ".str(trim($body))->limit(120),
                ['complaint_id' => $complaint->id, 'complaint_number' => $complaint->complaint_number]
            );
        }

        return $comment->load('author');
    }

    public function recordStatusHistory(
        Complaint $complaint,
        ?ComplaintStatus $fromStatus,
        ComplaintStatus $toStatus,
        ?User $actor = null,
        ?string $reason = null,
        array $metadata = []
    ): ComplaintStatusHistory {
        return ComplaintStatusHistory::query()->create([
            'complaint_id' => $complaint->id,
            'from_status' => $fromStatus?->value,
            'to_status' => $toStatus->value,
            'changed_by_user_id' => $actor?->id,
            'reason' => $reason,
            'metadata' => $metadata !== [] ? $metadata : null,
            'created_at' => now(config('app.timezone', 'Asia/Colombo')),
        ]);
    }

    private function resolveCustomer(User $actor, array $data): Customer
    {
        if ($actor->isCustomer()) {
            $customer = $actor->customerProfile;
            if ($customer === null) {
                throw new DomainException('Customer profile is missing for this account.', 'MISSING_CUSTOMER_PROFILE', 422);
            }

            return $customer;
        }

        if (empty($data['customer_id'])) {
            throw new DomainException('A customer must be selected when logging a complaint as admin.', 'CUSTOMER_REQUIRED', 422);
        }

        return Customer::query()->findOrFail($data['customer_id']);
    }

    private function notifyAdmins(Complaint $complaint, string $title, string $message, string $eventType): void
    {
        $admins = User::role('admin')->where('is_active', true)->get();

        if ($admins->isNotEmpty()) {
            Notification::send($admins, new ComplaintActivityNotification($complaint, $title, $message, $eventType));
        }
    }

    private function notifyStakeholdersOnStatusChange(
        Complaint $complaint,
        ComplaintStatus $fromStatus,
        ComplaintStatus $toStatus,
        User $actor
    ): void {
        $title = "Complaint {$complaint->complaint_number}: {$toStatus->label()}";
        $message = "Status changed from {$fromStatus->label()} to {$toStatus->label()} by {$actor->name}.";

        $recipients = collect();

        if ($complaint->customer?->user && $complaint->customer->user->id !== $actor->id) {
            $recipients->push($complaint->customer->user);
        }

        $techUser = $complaint->activeAssignment?->technician?->user;
        if ($techUser && $techUser->id !== $actor->id) {
            $recipients->push($techUser);
        }

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients->unique('id'), new ComplaintActivityNotification(
                $complaint,
                $title,
                $message,
                'complaint_status_changed'
            ));
        }
    }
}
