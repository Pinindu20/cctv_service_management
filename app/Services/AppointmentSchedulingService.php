<?php

namespace App\Services;

use App\Enums\AppointmentProposalStatus;
use App\Enums\ComplaintStatus;
use App\Enums\NotificationEventType;
use App\Enums\ServiceVisitStatus;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintAppointmentProposal;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\User;
use App\Notifications\ComplaintActivityNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class AppointmentSchedulingService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly TechnicianAvailabilityService $availabilityService,
        private readonly ComplaintService $complaintService,
        private readonly ComplaintAssignmentService $assignmentService,
        private readonly LocationTrackingService $trackingService,
        private readonly NotificationDispatchService $notifier,
    ) {}

    /**
     * Propose an appointment window as the assigned technician (max 3 technician proposals per complaint).
     *
     * @param  array<string, mixed>  $data
     */
    public function proposeByTechnician(
        Complaint $complaint,
        Technician $technician,
        User $actor,
        array $data
    ): ComplaintAppointmentProposal {
        if ((int) $technician->user_id !== (int) $actor->id || ! $actor->is_active || ! $technician->isApproved()) {
            throw new DomainException(
                'Only active and approved technicians can propose service appointments.',
                'TECHNICIAN_NOT_APPROVED',
                403
            );
        }

        $tz = config('app.timezone', 'Asia/Colombo');
        [$startAt, $endAt, $durationMinutes] = $this->parseWindow($data, $tz);

        if ($startAt->lt(now($tz))) {
            throw new DomainException(
                'Proposed appointment start time must be in the future.',
                'PAST_APPOINTMENT_TIME',
                422
            );
        }

        return DB::transaction(function () use ($complaint, $technician, $actor, $data, $startAt, $endAt, $durationMinutes, $tz): ComplaintAppointmentProposal {
            /** @var Complaint $lockedComplaint */
            $lockedComplaint = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            /** @var Technician $lockedTech */
            $lockedTech = Technician::query()->with('user')->whereKey($technician->id)->lockForUpdate()->firstOrFail();

            $activeAssignment = $lockedComplaint->activeAssignment()->lockForUpdate()->first();
            if (! $activeAssignment || (int) $activeAssignment->technician_id !== (int) $lockedTech->id) {
                throw new DomainException(
                    'Only the currently assigned technician may propose an appointment for this complaint.',
                    'NOT_ASSIGNED_TECHNICIAN',
                    403
                );
            }

            if (! in_array($lockedComplaint->current_status, [
                ComplaintStatus::Assigned,
                ComplaintStatus::AppointmentProposed,
                ComplaintStatus::Reopened,
            ], true)) {
                throw new DomainException(
                    'Appointments cannot be proposed while complaint status is '.$lockedComplaint->current_status?->label().'.',
                    'INVALID_COMPLAINT_STATE_FOR_PROPOSAL',
                    422
                );
            }

            $existingProposals = ComplaintAppointmentProposal::query()
                ->where('complaint_id', $lockedComplaint->id)
                ->lockForUpdate()
                ->orderBy('attempt_number')
                ->get();

            if ($existingProposals->contains(fn (ComplaintAppointmentProposal $p): bool => $p->status === AppointmentProposalStatus::PendingCustomerApproval)) {
                throw new DomainException(
                    'An appointment proposal is already awaiting customer approval for this complaint.',
                    'PROPOSAL_ALREADY_PENDING',
                    422
                );
            }

            $maxAttempts = (int) config('service_management.scheduling.max_appointment_proposals', 3);
            $technicianAttempts = $existingProposals->where('is_admin_intervention', false)->count();

            if ($technicianAttempts >= $maxAttempts) {
                throw new DomainException(
                    "Maximum of {$maxAttempts} appointment proposals reached for this complaint. Admin intervention is required.",
                    'MAX_PROPOSALS_REACHED',
                    422
                );
            }

            // Validate technician working hours, leave, special availability, and confirmed visit overlaps
            $this->availabilityService->assertAvailableForAppointment($lockedTech, $startAt, $endAt);

            // Prevent overlapping pending customer approvals for the same technician
            $hasPendingOverlap = ComplaintAppointmentProposal::query()
                ->where('technician_id', $lockedTech->id)
                ->where('status', AppointmentProposalStatus::PendingCustomerApproval->value)
                ->where('proposed_start_at', '<', $endAt->format('Y-m-d H:i:s'))
                ->where('proposed_end_at', '>', $startAt->format('Y-m-d H:i:s'))
                ->exists();

            if ($hasPendingOverlap) {
                throw new DomainException(
                    'You already have another pending appointment proposal overlapping this time window.',
                    'PROPOSAL_TIME_CONFLICT',
                    422
                );
            }

            $nextAttempt = ((int) ($existingProposals->max('attempt_number') ?? 0)) + 1;

            $proposal = ComplaintAppointmentProposal::query()->create([
                'complaint_id' => $lockedComplaint->id,
                'technician_id' => $lockedTech->id,
                'proposed_by_user_id' => $actor->id,
                'attempt_number' => $nextAttempt,
                'is_admin_intervention' => false,
                'appointment_date' => $startAt->toDateString(),
                'start_time' => $startAt->format('H:i:s'),
                'end_time' => $endAt->format('H:i:s'),
                'proposed_start_at' => $startAt,
                'proposed_end_at' => $endAt,
                'estimated_duration_minutes' => $durationMinutes,
                'work_plan' => trim((string) $data['work_plan']),
                'additional_notes' => isset($data['additional_notes']) ? trim((string) $data['additional_notes']) : null,
                'status' => AppointmentProposalStatus::PendingCustomerApproval,
            ]);

            $this->complaintService->transitionStatus(
                $lockedComplaint,
                ComplaintStatus::AwaitingCustomerApproval,
                $actor,
                "Appointment proposal Attempt #{$nextAttempt} for {$startAt->format('d M Y, h:i A')} - {$endAt->format('h:i A')} ({$tz}).",
                ['proposal_id' => $proposal->id, 'attempt_number' => $nextAttempt]
            );

            $freshComplaint = $lockedComplaint->fresh(['customer.user', 'worksite']);
            if ($freshComplaint->customer?->user) {
                $this->notifier->sendToUser(
                    $freshComplaint->customer->user,
                    NotificationEventType::AppointmentProposed,
                    "Appointment Proposed for {$freshComplaint->complaint_number}",
                    "Attempt #{$nextAttempt}: {$actor->name} proposed {$startAt->format('d M Y, h:i A')} - {$endAt->format('h:i A')}. Please review and respond.",
                    ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number, 'proposal_id' => $proposal->id],
                    "apt_proposed:{$proposal->id}",
                    true
                );
            }

            return $proposal->fresh(['technician.user', 'proposedBy', 'complaint']);
        });
    }

    /**
     * Customer accepts the pending appointment proposal -> confirms ServiceVisit & moves complaint to Scheduled.
     */
    public function acceptProposal(ComplaintAppointmentProposal $proposal, User $customerUser): ServiceVisit
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($proposal, $customerUser, $tz): ServiceVisit {
            /** @var ComplaintAppointmentProposal $lockedProposal */
            $lockedProposal = ComplaintAppointmentProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            if ($lockedProposal->status !== AppointmentProposalStatus::PendingCustomerApproval) {
                throw new DomainException(
                    'Only pending appointment proposals can be accepted.',
                    'PROPOSAL_NOT_PENDING',
                    422
                );
            }

            /** @var Complaint $lockedComplaint */
            $lockedComplaint = Complaint::query()->whereKey($lockedProposal->complaint_id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedComplaint->current_status, [
                ComplaintStatus::Cancelled,
                ComplaintStatus::Completed,
                ComplaintStatus::Resolved,
                ComplaintStatus::Closed,
            ], true)) {
                throw new DomainException(
                    'Cannot confirm an appointment for a closed or cancelled complaint.',
                    'COMPLAINT_CLOSED',
                    422
                );
            }

            /** @var Technician $technician */
            $technician = Technician::query()->with('user')->whereKey($lockedProposal->technician_id)->lockForUpdate()->firstOrFail();

            $startAt = $lockedProposal->proposed_start_at->copy()->timezone($tz);
            $endAt = $lockedProposal->proposed_end_at->copy()->timezone($tz);

            // Re-validate technician schedule & overlap at acceptance time
            $this->availabilityService->assertAvailableForAppointment($technician, $startAt, $endAt);

            $visit = ServiceVisit::query()->create([
                'visit_number' => $this->codeGenerator->nextVisitCode(),
                'visit_type' => 'complaint',
                'complaint_id' => $lockedComplaint->id,
                'worksite_id' => $lockedComplaint->worksite_id,
                'technician_id' => $technician->id,
                'scheduled_by_user_id' => $lockedProposal->proposed_by_user_id,
                'scheduled_start_at' => $startAt,
                'scheduled_end_at' => $endAt,
                'status' => ServiceVisitStatus::Scheduled,
                'notes' => trim($lockedProposal->work_plan.($lockedProposal->additional_notes ? "\nNotes: ".$lockedProposal->additional_notes : '')),
            ]);

            $now = now($tz);
            $lockedProposal->update([
                'status' => AppointmentProposalStatus::Accepted,
                'service_visit_id' => $visit->id,
                'responded_by_user_id' => $customerUser->id,
                'responded_at' => $now,
            ]);

            $this->complaintService->transitionStatus(
                $lockedComplaint,
                ComplaintStatus::Scheduled,
                $customerUser,
                "Customer accepted appointment Attempt #{$lockedProposal->attempt_number} ({$visit->visit_number} on {$startAt->format('d M Y, h:i A')}).",
                ['proposal_id' => $lockedProposal->id, 'service_visit_id' => $visit->id]
            );

            if ($technician->user) {
                $this->notifier->sendToUser(
                    $technician->user,
                    NotificationEventType::AppointmentAccepted,
                    "Appointment Accepted: {$visit->visit_number}",
                    "{$customerUser->name} confirmed your appointment on {$startAt->format('d M Y, h:i A')} for {$lockedComplaint->complaint_number}.",
                    ['complaint_id' => $lockedComplaint->id, 'complaint_number' => $lockedComplaint->complaint_number, 'service_visit_id' => $visit->id],
                    "apt_accepted:{$lockedProposal->id}",
                    true
                );
            }

            if ($lockedComplaint->customer?->user) {
                $this->notifier->sendToUser(
                    $lockedComplaint->customer->user,
                    NotificationEventType::AppointmentConfirmed,
                    "Appointment Confirmed: {$visit->visit_number}",
                    "Your visit with {$technician->user?->name} is scheduled for {$startAt->format('d M Y, h:i A')}.",
                    ['complaint_id' => $lockedComplaint->id, 'complaint_number' => $lockedComplaint->complaint_number, 'service_visit_id' => $visit->id],
                    "apt_confirmed_customer:{$visit->id}",
                    true
                );
            }

            return $visit->fresh(['complaint', 'worksite', 'technician.user']);
        });
    }

    /**
     * Customer rejects proposal & requests reschedule; escalates to Admin Review Required after 3rd rejection.
     */
    public function rejectProposal(
        ComplaintAppointmentProposal $proposal,
        User $customerUser,
        string $reason
    ): ComplaintAppointmentProposal {
        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($proposal, $customerUser, $reason, $tz): ComplaintAppointmentProposal {
            /** @var ComplaintAppointmentProposal $lockedProposal */
            $lockedProposal = ComplaintAppointmentProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            if ($lockedProposal->status !== AppointmentProposalStatus::PendingCustomerApproval) {
                throw new DomainException(
                    'Only pending appointment proposals can be rejected.',
                    'PROPOSAL_NOT_PENDING',
                    422
                );
            }

            /** @var Complaint $lockedComplaint */
            $lockedComplaint = Complaint::query()->whereKey($lockedProposal->complaint_id)->lockForUpdate()->firstOrFail();

            $cleanReason = trim($reason);
            $lockedProposal->update([
                'status' => AppointmentProposalStatus::Rejected,
                'responded_by_user_id' => $customerUser->id,
                'responded_at' => now($tz),
                'rejection_reason' => $cleanReason,
            ]);

            $maxAttempts = (int) config('service_management.scheduling.max_appointment_proposals', 3);
            $technicianProposalsCount = ComplaintAppointmentProposal::query()
                ->where('complaint_id', $lockedComplaint->id)
                ->where('is_admin_intervention', false)
                ->count();

            $freshComplaint = $lockedComplaint->fresh(['customer.user', 'activeAssignment.technician.user']);
            $techUser = $freshComplaint->activeAssignment?->technician?->user;

            if ($technicianProposalsCount >= $maxAttempts) {
                $this->complaintService->transitionStatus(
                    $lockedComplaint,
                    ComplaintStatus::AdminReviewRequired,
                    $customerUser,
                    "Attempt #{$lockedProposal->attempt_number} rejected ({$cleanReason}). Maximum {$maxAttempts} attempts reached; moved to Admin Review Required.",
                    ['proposal_id' => $lockedProposal->id, 'attempt_number' => $lockedProposal->attempt_number]
                );

                $this->notifier->sendToAdmins(
                    NotificationEventType::AppointmentEscalation,
                    "Appointment Escalation: {$freshComplaint->complaint_number}",
                    "Customer rejected the 3rd appointment proposal ({$cleanReason}). Admin review and manual scheduling required.",
                    ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number],
                    "apt_escalation:{$lockedProposal->id}",
                    true
                );

                if ($techUser) {
                    $this->notifier->sendToUser(
                        $techUser,
                        NotificationEventType::AppointmentRejected,
                        "Appointment Rejected: {$freshComplaint->complaint_number}",
                        "3rd appointment proposal was rejected ({$cleanReason}). Ticket escalated to Admin Review Required.",
                        ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number],
                        "apt_rejected:{$lockedProposal->id}",
                        true
                    );
                }
            } else {
                $this->complaintService->transitionStatus(
                    $lockedComplaint,
                    ComplaintStatus::Assigned,
                    $customerUser,
                    "Customer requested reschedule on Attempt #{$lockedProposal->attempt_number}: {$cleanReason}",
                    ['proposal_id' => $lockedProposal->id, 'attempt_number' => $lockedProposal->attempt_number]
                );

                if ($techUser) {
                    $this->notifier->sendToUser(
                        $techUser,
                        NotificationEventType::AppointmentReschedulingRequested,
                        "Rescheduling Requested: {$freshComplaint->complaint_number}",
                        "Customer declined Attempt #{$lockedProposal->attempt_number} ({$cleanReason}). Please propose a new date and time.",
                        ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number],
                        "apt_resched_req:{$lockedProposal->id}",
                        false
                    );
                }
            }

            return $lockedProposal->fresh(['technician.user', 'complaint']);
        });
    }

    /**
     * Admin intervention to directly schedule or reschedule a complaint appointment without the 3-attempt cap.
     *
     * @param  array<string, mixed>  $data
     */
    public function adminScheduleAppointment(
        Complaint $complaint,
        int $technicianId,
        User $adminUser,
        array $data
    ): ServiceVisit {
        $tz = config('app.timezone', 'Asia/Colombo');
        [$startAt, $endAt, $durationMinutes] = $this->parseWindow($data, $tz);

        if ($startAt->lt(now($tz))) {
            throw new DomainException(
                'Appointment start time must be in the future.',
                'PAST_APPOINTMENT_TIME',
                422
            );
        }

        return DB::transaction(function () use ($complaint, $technicianId, $adminUser, $data, $startAt, $endAt, $durationMinutes, $tz): ServiceVisit {
            /** @var Complaint $lockedComplaint */
            $lockedComplaint = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedComplaint->current_status, [
                ComplaintStatus::Completed,
                ComplaintStatus::Resolved,
                ComplaintStatus::Closed,
                ComplaintStatus::Cancelled,
            ], true)) {
                throw new DomainException(
                    'Cannot schedule an appointment on a closed or cancelled complaint.',
                    'COMPLAINT_CLOSED',
                    422
                );
            }

            /** @var Technician $technician */
            $technician = Technician::query()->with('user')->whereKey($technicianId)->lockForUpdate()->firstOrFail();

            // Cancel any active scheduled visits on this complaint before validating overlaps so rescheduling works cleanly
            $existingVisits = ServiceVisit::query()
                ->where('complaint_id', $lockedComplaint->id)
                ->where('status', ServiceVisitStatus::Scheduled->value)
                ->lockForUpdate()
                ->get();

            foreach ($existingVisits as $oldVisit) {
                $oldVisit->update([
                    'status' => ServiceVisitStatus::Cancelled,
                    'cancelled_at' => now($tz),
                    'cancellation_reason' => 'Rescheduled by admin '.$adminUser->name,
                ]);
            }

            $this->availabilityService->assertAvailableForAppointment($technician, $startAt, $endAt);

            $currentActive = $lockedComplaint->activeAssignment()->lockForUpdate()->first();
            if (! $currentActive || (int) $currentActive->technician_id !== (int) $technician->id) {
                $this->assignmentService->assignTechnician(
                    $lockedComplaint,
                    $technician->id,
                    $adminUser,
                    'Assigned during admin schedule resolution',
                    'Reassigned during admin appointment scheduling'
                );
                $lockedComplaint->refresh();
            }

            ComplaintAppointmentProposal::query()
                ->where('complaint_id', $lockedComplaint->id)
                ->where('status', AppointmentProposalStatus::PendingCustomerApproval->value)
                ->update([
                    'status' => AppointmentProposalStatus::Superseded,
                    'responded_by_user_id' => $adminUser->id,
                    'responded_at' => now($tz),
                ]);

            $visit = ServiceVisit::query()->create([
                'visit_number' => $this->codeGenerator->nextVisitCode(),
                'visit_type' => 'complaint',
                'complaint_id' => $lockedComplaint->id,
                'worksite_id' => $lockedComplaint->worksite_id,
                'technician_id' => $technician->id,
                'scheduled_by_user_id' => $adminUser->id,
                'scheduled_start_at' => $startAt,
                'scheduled_end_at' => $endAt,
                'status' => ServiceVisitStatus::Scheduled,
                'notes' => trim((string) ($data['work_plan'] ?? 'Scheduled by Admin').(! empty($data['additional_notes']) ? "\nNotes: ".$data['additional_notes'] : '')),
            ]);

            $nextAttempt = ((int) ComplaintAppointmentProposal::query()->where('complaint_id', $lockedComplaint->id)->max('attempt_number')) + 1;

            ComplaintAppointmentProposal::query()->create([
                'complaint_id' => $lockedComplaint->id,
                'technician_id' => $technician->id,
                'proposed_by_user_id' => $adminUser->id,
                'service_visit_id' => $visit->id,
                'attempt_number' => $nextAttempt,
                'is_admin_intervention' => true,
                'appointment_date' => $startAt->toDateString(),
                'start_time' => $startAt->format('H:i:s'),
                'end_time' => $endAt->format('H:i:s'),
                'proposed_start_at' => $startAt,
                'proposed_end_at' => $endAt,
                'estimated_duration_minutes' => $durationMinutes,
                'work_plan' => trim((string) ($data['work_plan'] ?? 'Scheduled via Admin Intervention')),
                'additional_notes' => $data['additional_notes'] ?? null,
                'status' => AppointmentProposalStatus::Accepted,
                'responded_by_user_id' => $adminUser->id,
                'responded_at' => now($tz),
            ]);

            if ($lockedComplaint->current_status !== ComplaintStatus::Scheduled) {
                $this->complaintService->transitionStatus(
                    $lockedComplaint,
                    ComplaintStatus::Scheduled,
                    $adminUser,
                    "Admin scheduled appointment {$visit->visit_number} for {$startAt->format('d M Y, h:i A')} ({$tz}).",
                    ['service_visit_id' => $visit->id, 'admin_intervention' => true]
                );
            } else {
                $this->complaintService->recordStatusHistory(
                    $lockedComplaint,
                    ComplaintStatus::Scheduled,
                    ComplaintStatus::Scheduled,
                    $adminUser,
                    "Admin rescheduled appointment to {$visit->visit_number} ({$startAt->format('d M Y, h:i A')}).",
                    ['service_visit_id' => $visit->id, 'admin_intervention' => true]
                );
            }

            $freshComplaint = $lockedComplaint->fresh(['customer.user']);
            $isReschedule = $existingVisits->isNotEmpty();

            if ($freshComplaint->customer?->user) {
                $this->notifier->sendToUser(
                    $freshComplaint->customer->user,
                    $isReschedule ? NotificationEventType::AppointmentRescheduled : NotificationEventType::AppointmentConfirmed,
                    ($isReschedule ? 'Appointment Rescheduled' : 'Appointment Confirmed').": {$visit->visit_number}",
                    "Visit for {$freshComplaint->complaint_number} scheduled on {$startAt->format('d M Y, h:i A')} - {$endAt->format('h:i A')}.",
                    ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number, 'service_visit_id' => $visit->id],
                    "admin_sched_cust:{$visit->id}",
                    true
                );
            }

            if ($technician->user && $technician->user->id !== $adminUser->id) {
                $this->notifier->sendToUser(
                    $technician->user,
                    NotificationEventType::AppointmentConfirmed,
                    "Appointment Confirmed: {$visit->visit_number}",
                    "Admin confirmed visit for {$freshComplaint->complaint_number} on {$startAt->format('d M Y, h:i A')} - {$endAt->format('h:i A')}.",
                    ['complaint_id' => $freshComplaint->id, 'complaint_number' => $freshComplaint->complaint_number, 'service_visit_id' => $visit->id],
                    "admin_sched_tech:{$visit->id}",
                    true
                );
            }

            return $visit->fresh(['complaint', 'worksite', 'technician.user']);
        });
    }

    public function cancelVisit(ServiceVisit $visit, User $adminUser, string $reason): ServiceVisit
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($visit, $adminUser, $reason, $tz): ServiceVisit {
            /** @var ServiceVisit $lockedVisit */
            $lockedVisit = ServiceVisit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedVisit->status, [ServiceVisitStatus::Scheduled, ServiceVisitStatus::EnRoute], true)) {
                throw new DomainException(
                    'Only scheduled or en-route appointments can be cancelled.',
                    'VISIT_CANCELLATION_NOT_ALLOWED',
                    422
                );
            }

            $lockedVisit->update([
                'status' => ServiceVisitStatus::Cancelled,
                'cancelled_at' => now($tz),
                'cancellation_reason' => trim($reason),
            ]);

            $this->trackingService->endActiveSessionsForVisit($lockedVisit);

            ComplaintAppointmentProposal::query()
                ->where('service_visit_id', $lockedVisit->id)
                ->update(['status' => AppointmentProposalStatus::Cancelled]);

            if ($lockedVisit->complaint && $lockedVisit->complaint->current_status === ComplaintStatus::Scheduled) {
                $this->complaintService->transitionStatus(
                    $lockedVisit->complaint,
                    ComplaintStatus::Assigned,
                    $adminUser,
                    "Appointment {$lockedVisit->visit_number} cancelled: {$reason}"
                );
            }

            if ($lockedVisit->technician?->user) {
                $this->notifier->sendToUser(
                    $lockedVisit->technician->user,
                    NotificationEventType::JobCancelled,
                    "Visit Cancelled: {$lockedVisit->visit_number}",
                    "Appointment {$lockedVisit->visit_number} was cancelled ({$reason}).",
                    ['complaint_id' => $lockedVisit->complaint_id, 'service_visit_id' => $lockedVisit->id],
                    "visit_cancelled:{$lockedVisit->id}",
                    true
                );
            }

            return $lockedVisit->fresh(['complaint', 'technician.user', 'worksite']);
        });
    }

    /**
     * Build Admin Calendar & Filtering dataset in Asia/Colombo.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getAdminCalendarData(array $filters = []): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $monthInput = $filters['month'] ?? now($tz)->format('Y-m');
        $monthStart = Carbon::createFromFormat('Y-m', $monthInput, $tz)?->startOfMonth() ?? now($tz)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $technicianId = $filters['technician_id'] ?? null;
        $customerId = $filters['customer_id'] ?? null;
        $viewFilter = $filters['view_filter'] ?? 'all';

        $visits = ServiceVisit::query()
            ->with(['complaint.customer.user', 'complaint.priority', 'worksite.district', 'technician.user'])
            ->when($technicianId, fn ($q, $id) => $q->where('technician_id', $id))
            ->when($customerId, fn ($q, $id) => $q->whereHas('worksite', fn ($wq) => $wq->where('customer_id', $id)))
            ->when($viewFilter === 'upcoming', fn ($q) => $q
                ->whereIn('status', [
                    ServiceVisitStatus::Scheduled->value,
                    ServiceVisitStatus::EnRoute->value,
                    ServiceVisitStatus::Arrived->value,
                    ServiceVisitStatus::InProgress->value,
                ])
                ->where('scheduled_end_at', '>=', now($tz)))
            ->when($viewFilter === 'cancelled', fn ($q) => $q->where('status', ServiceVisitStatus::Cancelled->value))
            ->orderBy('scheduled_start_at')
            ->get();

        $calendarVisits = $visits->filter(function (ServiceVisit $visit) use ($monthStart, $monthEnd, $tz): bool {
            $localStart = $visit->scheduled_start_at?->copy()->timezone($tz);

            return $localStart !== null && $localStart->betweenIncluded($monthStart, $monthEnd);
        });

        $pendingProposals = ComplaintAppointmentProposal::query()
            ->with(['complaint.customer.user', 'complaint.worksite', 'technician.user'])
            ->where('status', AppointmentProposalStatus::PendingCustomerApproval->value)
            ->when($technicianId, fn ($q, $id) => $q->where('technician_id', $id))
            ->when($customerId, fn ($q, $id) => $q->whereHas('complaint', fn ($cq) => $cq->where('customer_id', $id)))
            ->orderBy('proposed_start_at')
            ->get();

        $cancelledVisits = ServiceVisit::query()
            ->with(['complaint.customer.user', 'worksite', 'technician.user'])
            ->where('status', ServiceVisitStatus::Cancelled->value)
            ->when($technicianId, fn ($q, $id) => $q->where('technician_id', $id))
            ->when($customerId, fn ($q, $id) => $q->whereHas('worksite', fn ($wq) => $wq->where('customer_id', $id)))
            ->latest('cancelled_at')
            ->get();

        $adminReviewComplaints = Complaint::query()
            ->with(['customer.user', 'worksite', 'priority', 'activeAssignment.technician.user', 'appointmentProposals'])
            ->where('current_status', ComplaintStatus::AdminReviewRequired->value)
            ->when($customerId, fn ($q, $id) => $q->where('customer_id', $id))
            ->latest()
            ->get();

        $eventsByDate = [];
        foreach ($calendarVisits as $visit) {
            $dateKey = $visit->scheduled_start_at->copy()->timezone($tz)->toDateString();
            $eventsByDate[$dateKey][] = [
                'kind' => 'visit',
                'visit' => $visit,
            ];
        }

        foreach ($pendingProposals as $proposal) {
            $localProposalStart = $proposal->proposed_start_at->copy()->timezone($tz);
            if ($localProposalStart->betweenIncluded($monthStart, $monthEnd)) {
                $dateKey = $localProposalStart->toDateString();
                $eventsByDate[$dateKey][] = [
                    'kind' => 'proposal',
                    'proposal' => $proposal,
                ];
            }
        }

        $upcomingCount = ServiceVisit::query()
            ->whereIn('status', [
                ServiceVisitStatus::Scheduled->value,
                ServiceVisitStatus::EnRoute->value,
                ServiceVisitStatus::Arrived->value,
                ServiceVisitStatus::InProgress->value,
            ])
            ->where('scheduled_end_at', '>=', now($tz))
            ->count();

        return [
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
            'visits' => $visits,
            'pendingProposals' => $pendingProposals,
            'cancelledVisits' => $cancelledVisits,
            'adminReviewComplaints' => $adminReviewComplaints,
            'eventsByDate' => $eventsByDate,
            'summary' => [
                'upcoming' => $upcomingCount,
                'pending_approvals' => $pendingProposals->count(),
                'cancelled' => $cancelledVisits->count(),
                'admin_review' => $adminReviewComplaints->count(),
            ],
        ];
    }

    /**
     * Parse appointment_date + start_time + end_time in Asia/Colombo.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Carbon, 1: Carbon, 2: int}
     */
    private function parseWindow(array $data, string $tz): array
    {
        $date = (string) $data['appointment_date'];
        $startRaw = strlen((string) $data['start_time']) === 5 ? $data['start_time'].':00' : (string) $data['start_time'];
        $endRaw = strlen((string) $data['end_time']) === 5 ? $data['end_time'].':00' : (string) $data['end_time'];

        $startAt = Carbon::createFromFormat('Y-m-d H:i:s', "{$date} {$startRaw}", $tz);
        $endAt = Carbon::createFromFormat('Y-m-d H:i:s', "{$date} {$endRaw}", $tz);

        if (! $startAt || ! $endAt || $endAt->lessThanOrEqualTo($startAt)) {
            throw new DomainException(
                'End time must be after start time on the appointment date.',
                'INVALID_APPOINTMENT_WINDOW',
                422
            );
        }

        $computedMinutes = (int) $startAt->diffInMinutes($endAt);
        $duration = isset($data['estimated_duration_minutes']) && (int) $data['estimated_duration_minutes'] > 0
            ? (int) $data['estimated_duration_minutes']
            : $computedMinutes;

        return [$startAt, $endAt, $duration];
    }
}
