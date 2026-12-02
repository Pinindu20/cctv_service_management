<?php

namespace App\Services;

use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianDutyStatus;
use App\Events\TechnicianLocationUpdated;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianLocationSession;
use App\Models\TechnicianLocationUpdate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class LocationTrackingService
{
    public function startSession(Technician $technician, User $actor, array $data): TechnicianLocationSession
    {
        if ((int) $technician->user_id !== (int) $actor->id || ! $actor->is_active || ! $technician->isApproved()) {
            throw new DomainException(
                'Only active and approved technicians may initiate a location tracking session.',
                'TECHNICIAN_NOT_AUTHORIZED',
                403
            );
        }

        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);
        $sessionType = (string) ($data['session_type'] ?? 'en_route');
        $visit = null;

        if (! empty($data['service_visit_id'])) {
            $visit = ServiceVisit::query()->with('complaint')->findOrFail($data['service_visit_id']);

            if ((int) $visit->technician_id !== (int) $technician->id) {
                throw new DomainException(
                    'You cannot start a tracking session for another technician\'s appointment.',
                    'FORBIDDEN_VISIT_TRACKING',
                    403
                );
            }

            if (! in_array($visit->status, [
                ServiceVisitStatus::Scheduled,
                ServiceVisitStatus::EnRoute,
                ServiceVisitStatus::Arrived,
                ServiceVisitStatus::InProgress,
            ], true)) {
                throw new DomainException(
                    'Location tracking can only run for active or upcoming appointments.',
                    'INELIGIBLE_VISIT_FOR_TRACKING',
                    422
                );
            }
        } else {
            if ($sessionType !== 'shift') {
                throw new DomainException(
                    'An active service visit ID is required for job-scoped location tracking.',
                    'WORK_CONTEXT_REQUIRED',
                    422
                );
            }

            if (! $technician->is_available_for_dispatch || $technician->duty_status === TechnicianDutyStatus::OffDuty) {
                throw new DomainException(
                    'Shift tracking is permitted only while technician is on-duty and available for dispatch.',
                    'CONTINUOUS_TRACKING_PROHIBITED',
                    422
                );
            }
        }

        return DB::transaction(function () use ($technician, $actor, $data, $visit, $sessionType, $now): TechnicianLocationSession {
            /** @var Technician $lockedTech */
            $lockedTech = Technician::query()->whereKey($technician->id)->lockForUpdate()->firstOrFail();

            // Close any previous open tracking sessions cleanly so only 1 active session exists
            TechnicianLocationSession::query()
                ->where('technician_id', $lockedTech->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'ended',
                    'ended_at' => $now,
                ]);

            $expiryHours = (int) config('service_management.tracking.session_expiry_hours', 12);

            $session = TechnicianLocationSession::query()->create([
                'technician_id' => $lockedTech->id,
                'service_visit_id' => $visit?->id,
                'complaint_id' => $visit?->complaint_id,
                'session_type' => $sessionType,
                'status' => 'active',
                'started_at' => $now,
                'expires_at' => $now->copy()->addHours($expiryHours),
                'last_ping_at' => $now,
                'start_latitude' => $data['latitude'] ?? null,
                'start_longitude' => $data['longitude'] ?? null,
                'device_platform' => $data['device_platform'] ?? null,
                'app_version' => $data['app_version'] ?? null,
            ]);

            if (isset($data['latitude'], $data['longitude'])) {
                $this->recordUpdate($lockedTech, $actor, [
                    'location_session_id' => $session->id,
                    'latitude' => $data['latitude'],
                    'longitude' => $data['longitude'],
                    'accuracy_m' => $data['accuracy_m'] ?? null,
                    'speed_mps' => $data['speed_mps'] ?? null,
                    'heading_deg' => $data['heading_deg'] ?? null,
                    'recorded_at' => $data['recorded_at'] ?? $now->toIso8601String(),
                ]);
            }

            return $session->fresh(['serviceVisit.complaint', 'technician.user']);
        });
    }

    /**
     * Record a single location update or batch of updates for an active tracking session.
     *
     * @return array<string, mixed>
     */
    public function recordUpdate(Technician $technician, User $actor, array $data): array
    {
        if ((int) $technician->user_id !== (int) $actor->id || ! $actor->is_active || ! $technician->isApproved()) {
            throw new DomainException('Unauthorized technician location update.', 'TECHNICIAN_NOT_AUTHORIZED', 403);
        }

        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);
        $maxAgeMinutes = (int) config('service_management.tracking.max_update_age_minutes', 60);
        $maxFutureSeconds = (int) config('service_management.tracking.max_future_drift_seconds', 300);

        return DB::transaction(function () use ($technician, $data, $tz, $now, $maxAgeMinutes, $maxFutureSeconds): array {
            /** @var TechnicianLocationSession $session */
            $session = TechnicianLocationSession::query()
                ->with(['serviceVisit.complaint', 'technician.user'])
                ->whereKey($data['location_session_id'])
                ->where('technician_id', $technician->id)
                ->lockForUpdate()
                ->first();

            if (! $session) {
                throw new DomainException('Tracking session not found for this technician.', 'SESSION_NOT_FOUND', 404);
            }

            if ($session->status !== 'active') {
                throw new DomainException('Cannot record coordinates into an ended or expired tracking session.', 'TRACKING_SESSION_INACTIVE', 422);
            }

            if ($session->expires_at && $session->expires_at->lessThanOrEqualTo($now)) {
                $session->update(['status' => 'expired', 'ended_at' => $now]);

                throw new DomainException('Tracking session has expired. Start a new session for an active job.', 'TRACKING_SESSION_EXPIRED', 422);
            }

            if ($session->serviceVisit && ! in_array($session->serviceVisit->status, [
                ServiceVisitStatus::Scheduled,
                ServiceVisitStatus::EnRoute,
                ServiceVisitStatus::Arrived,
                ServiceVisitStatus::InProgress,
            ], true)) {
                $session->update(['status' => 'ended', 'ended_at' => $now]);

                throw new DomainException('Tracking session closed because the assigned job is completed or cancelled.', 'VISIT_NO_LONGER_ACTIVE', 422);
            }

            $points = isset($data['points']) && is_array($data['points']) ? $data['points'] : [$data];
            $latestRecordedAt = null;
            $latestRow = null;
            $storedCount = 0;

            foreach ($points as $point) {
                if (! empty($point['is_mocked'])) {
                    throw new DomainException('Mocked GPS locations are rejected by tracking policy.', 'MOCK_LOCATION_REJECTED', 422);
                }

                $recordedAt = isset($point['recorded_at'])
                    ? Carbon::parse((string) $point['recorded_at'])->timezone($tz)
                    : $now->copy();

                if ($recordedAt->lt($now->copy()->subMinutes($maxAgeMinutes))) {
                    throw new DomainException(
                        "Location update is excessively stale (older than {$maxAgeMinutes} minutes).",
                        'STALE_LOCATION_UPDATE',
                        422
                    );
                }

                if ($recordedAt->gt($now->copy()->addSeconds($maxFutureSeconds))) {
                    throw new DomainException('Location timestamp cannot be significantly in the future.', 'INVALID_LOCATION_TIMESTAMP', 422);
                }

                $row = TechnicianLocationUpdate::query()->create([
                    'location_session_id' => $session->id,
                    'technician_id' => $technician->id,
                    'latitude' => round((float) $point['latitude'], 7),
                    'longitude' => round((float) $point['longitude'], 7),
                    'accuracy_m' => isset($point['accuracy_m']) ? round((float) $point['accuracy_m'], 2) : null,
                    'speed_mps' => isset($point['speed_mps']) ? round((float) $point['speed_mps'], 2) : null,
                    'heading_deg' => isset($point['heading_deg']) ? round((float) $point['heading_deg'], 2) : null,
                    'altitude_m' => isset($point['altitude_m']) ? round((float) $point['altitude_m'], 2) : null,
                    'battery_percentage' => $point['battery_percentage'] ?? null,
                    'is_mocked' => false,
                    'recorded_at' => $recordedAt,
                    'created_at' => $now,
                ]);

                $storedCount++;

                if ($latestRecordedAt === null || $recordedAt->greaterThanOrEqualTo($latestRecordedAt)) {
                    $latestRecordedAt = $recordedAt;
                    $latestRow = $row;
                }
            }

            if ($latestRow instanceof TechnicianLocationUpdate) {
                $technician->update([
                    'last_latitude' => $latestRow->latitude,
                    'last_longitude' => $latestRow->longitude,
                    'last_location_accuracy_m' => $latestRow->accuracy_m,
                    'last_location_at' => $latestRecordedAt,
                ]);

                $session->update(['last_ping_at' => $now]);

                $customerComplaintId = ($session->serviceVisit && $this->isVisitEligibleForCustomerTracking($session->serviceVisit))
                    ? $session->serviceVisit->complaint_id
                    : null;

                $payload = [
                    'session_id' => $session->id,
                    'session_type' => $session->session_type,
                    'technician_id' => $technician->id,
                    'employee_code' => $technician->employee_code,
                    'technician_name' => $technician->user?->name,
                    'latitude' => (float) $latestRow->latitude,
                    'longitude' => (float) $latestRow->longitude,
                    'accuracy_m' => $latestRow->accuracy_m !== null ? (float) $latestRow->accuracy_m : null,
                    'speed_mps' => $latestRow->speed_mps !== null ? (float) $latestRow->speed_mps : null,
                    'heading_deg' => $latestRow->heading_deg !== null ? (float) $latestRow->heading_deg : null,
                    'recorded_at' => $latestRecordedAt?->toIso8601String(),
                    'complaint_number' => $session->serviceVisit?->complaint?->complaint_number,
                    'job_status' => $session->serviceVisit?->status?->value ?? $technician->duty_status?->value,
                ];

                try {
                    broadcast(new TechnicianLocationUpdated($payload, $customerComplaintId))->toOthers();
                } catch (Throwable) {
                    // Fallback HTTP polling remains active even if WebSocket server is offline
                }
            }

            return [
                'session_id' => $session->id,
                'stored_updates' => $storedCount,
                'recommended_interval_seconds' => (int) config('service_management.tracking.update_interval_seconds', 15),
                'last_recorded_at' => $latestRecordedAt?->toIso8601String(),
            ];
        });
    }

    public function endSession(
        TechnicianLocationSession $session,
        Technician $technician,
        array $data = []
    ): TechnicianLocationSession {
        if ((int) $session->technician_id !== (int) $technician->id) {
            throw new DomainException('You can only end your own tracking session.', 'FORBIDDEN_SESSION', 403);
        }

        if ($session->status !== 'active') {
            return $session;
        }

        $now = now(config('app.timezone', 'Asia/Colombo'));

        $session->update([
            'status' => 'ended',
            'ended_at' => $now,
            'end_latitude' => $data['latitude'] ?? $session->end_latitude,
            'end_longitude' => $data['longitude'] ?? $session->end_longitude,
        ]);

        return $session->fresh(['serviceVisit.complaint', 'technician.user']);
    }

    public function endActiveSessionsForVisit(ServiceVisit $visit): int
    {
        $now = now(config('app.timezone', 'Asia/Colombo'));

        return TechnicianLocationSession::query()
            ->where('service_visit_id', $visit->id)
            ->where('status', 'active')
            ->update([
                'status' => 'ended',
                'ended_at' => $now,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSessionStatus(Technician $technician): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);

        $activeSession = TechnicianLocationSession::query()
            ->with(['serviceVisit.complaint', 'serviceVisit.worksite'])
            ->where('technician_id', $technician->id)
            ->where('status', 'active')
            ->latest('started_at')
            ->first();

        if ($activeSession && $activeSession->expires_at && $activeSession->expires_at->lessThanOrEqualTo($now)) {
            $activeSession->update(['status' => 'expired', 'ended_at' => $now]);
            $activeSession = null;
        }

        return [
            'is_tracking' => $activeSession !== null,
            'active_session' => $activeSession ? [
                'id' => $activeSession->id,
                'session_type' => $activeSession->session_type,
                'status' => $activeSession->status,
                'service_visit_id' => $activeSession->service_visit_id,
                'visit_number' => $activeSession->serviceVisit?->visit_number,
                'complaint_id' => $activeSession->complaint_id,
                'complaint_number' => $activeSession->serviceVisit?->complaint?->complaint_number,
                'worksite_name' => $activeSession->serviceVisit?->worksite?->site_name,
                'started_at' => $activeSession->started_at?->copy()->timezone($tz)->toIso8601String(),
                'expires_at' => $activeSession->expires_at?->copy()->timezone($tz)->toIso8601String(),
                'last_ping_at' => $activeSession->last_ping_at?->copy()->timezone($tz)->toIso8601String(),
            ] : null,
            'policy' => [
                'update_interval_seconds' => (int) config('service_management.tracking.update_interval_seconds', 15),
                'retention_days' => (int) config('service_management.tracking.retention_days', 90),
                'scope_notice' => 'Location tracking is strictly limited to active job or on-duty dispatch sessions and terminates automatically upon job completion.',
            ],
        ];
    }

    /**
     * Strict customer privacy gate: customers may only see coordinates of the technician assigned
     * to their own complaint while an appointment is active/approaching or technician is On The Way.
     *
     * @throws AuthorizationException
     *
     * @return array<string, mixed>
     */
    public function getCustomerAssignedTechnicianLocation(User $customerUser, Complaint $complaint): array
    {
        if (! $customerUser->isCustomer() || $customerUser->customerProfile === null || (int) $complaint->customer_id !== (int) $customerUser->customerProfile->id) {
            throw new AuthorizationException('You are not authorized to access tracking for this complaint.');
        }

        $tz = config('app.timezone', 'Asia/Colombo');
        $eligibility = $this->checkComplaintTrackingEligibility($complaint);

        if (! $eligibility['eligible']) {
            return [
                'complaint_id' => $complaint->id,
                'complaint_number' => $complaint->complaint_number,
                'tracking_active' => false,
                'reason' => $eligibility['reason'],
                'location' => null,
            ];
        }

        /** @var ServiceVisit $visit */
        $visit = $eligibility['visit'];
        /** @var Technician $technician */
        $technician = $visit->technician;
        /** @var TechnicianLocationSession $session */
        $session = $eligibility['session'];

        return [
            'complaint_id' => $complaint->id,
            'complaint_number' => $complaint->complaint_number,
            'tracking_active' => true,
            'reason' => null,
            'visit' => [
                'id' => $visit->id,
                'visit_number' => $visit->visit_number,
                'status' => $visit->status?->value,
                'status_label' => $visit->status?->label(),
                'scheduled_start_at' => $visit->scheduled_start_at?->copy()->timezone($tz)->toIso8601String(),
                'scheduled_end_at' => $visit->scheduled_end_at?->copy()->timezone($tz)->toIso8601String(),
            ],
            'technician' => [
                'name' => $technician->user?->name,
                'employee_code' => $technician->employee_code,
                'position' => $technician->position?->name,
                'phone' => $technician->user?->phone,
            ],
            'location' => [
                'latitude' => (float) $technician->last_latitude,
                'longitude' => (float) $technician->last_longitude,
                'accuracy_m' => $technician->last_location_accuracy_m !== null ? (float) $technician->last_location_accuracy_m : null,
                'last_updated_at' => $technician->last_location_at?->copy()->timezone($tz)->toIso8601String(),
                'last_updated_human' => $technician->last_location_at?->copy()->timezone($tz)->format('d M Y, h:i:s A'),
                'session_type' => $session->session_type,
            ],
            'channel' => "private-customer.complaint.{$complaint->id}",
            'recommended_poll_seconds' => (int) config('service_management.tracking.update_interval_seconds', 15),
        ];
    }

    /**
     * Evaluate whether customer real-time tracking is permitted for a complaint right now.
     *
     * @return array{eligible: bool, reason: ?string, visit: ?ServiceVisit, session: ?TechnicianLocationSession}
     */
    public function checkComplaintTrackingEligibility(Complaint $complaint): array
    {
        $visit = ServiceVisit::query()
            ->with(['technician.user', 'technician.position'])
            ->where('complaint_id', $complaint->id)
            ->whereIn('status', [
                ServiceVisitStatus::EnRoute->value,
                ServiceVisitStatus::Arrived->value,
                ServiceVisitStatus::InProgress->value,
                ServiceVisitStatus::Scheduled->value,
            ])
            ->orderByRaw("CASE status WHEN 'en_route' THEN 1 WHEN 'arrived' THEN 2 WHEN 'in_progress' THEN 3 ELSE 4 END")
            ->orderBy('scheduled_start_at')
            ->first();

        if (! $visit) {
            return [
                'eligible' => false,
                'reason' => 'No active or upcoming confirmed service visit is available for tracking.',
                'visit' => null,
                'session' => null,
            ];
        }

        if (! $this->isVisitEligibleForCustomerTracking($visit)) {
            return [
                'eligible' => false,
                'reason' => 'Live location becomes visible when the technician is On The Way or shortly before your scheduled visit.',
                'visit' => $visit,
                'session' => null,
            ];
        }

        $now = now(config('app.timezone', 'Asia/Colombo'));
        $session = TechnicianLocationSession::query()
            ->where('technician_id', $visit->technician_id)
            ->where('status', 'active')
            ->where(function ($q) use ($visit): void {
                $q->where('service_visit_id', $visit->id)
                    ->orWhereNull('service_visit_id');
            })
            ->where(function ($q) use ($now): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->latest('started_at')
            ->first();

        if (! $session || $visit->technician?->last_latitude === null || $visit->technician?->last_longitude === null) {
            return [
                'eligible' => false,
                'reason' => 'Technician has not started an active live location session yet.',
                'visit' => $visit,
                'session' => null,
            ];
        }

        return [
            'eligible' => true,
            'reason' => null,
            'visit' => $visit,
            'session' => $session,
        ];
    }

    public function isVisitEligibleForCustomerTracking(ServiceVisit $visit): bool
    {
        if (in_array($visit->status, [
            ServiceVisitStatus::EnRoute,
            ServiceVisitStatus::Arrived,
            ServiceVisitStatus::InProgress,
        ], true)) {
            return true;
        }

        if ($visit->status !== ServiceVisitStatus::Scheduled || ! $visit->scheduled_start_at) {
            return false;
        }

        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);
        $approachingWindow = (int) config('service_management.tracking.approaching_window_minutes', 120);
        $start = $visit->scheduled_start_at->copy()->timezone($tz);
        $end = ($visit->scheduled_end_at ?? $start->copy()->addHours(2))->copy()->timezone($tz);

        return $now->greaterThanOrEqualTo($start->copy()->subMinutes($approachingWindow))
            && $now->lessThanOrEqualTo($end->copy()->addMinutes(60));
    }

    /**
     * Admin live tracking dashboard feed & filtering.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getAdminLiveTechnicians(string $filter = 'all', string $search = ''): Collection
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);
        $staleCutoff = $now->copy()->subMinutes((int) config('service_management.tracking.stale_threshold_minutes', 10));

        $technicians = Technician::query()
            ->approved()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->with([
                'user:id,name,phone',
                'position:id,name',
                'district:id,name',
                'town:id,name',
                'activeLocationSession.serviceVisit.complaint',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(function ($inner) use ($term): void {
                    $inner->where('employee_code', 'like', $term)
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $term));
                });
            })
            ->get();

        $activeVisitsByTech = ServiceVisit::query()
            ->with(['complaint', 'worksite'])
            ->whereIn('technician_id', $technicians->pluck('id'))
            ->whereIn('status', [
                ServiceVisitStatus::EnRoute->value,
                ServiceVisitStatus::Arrived->value,
                ServiceVisitStatus::InProgress->value,
                ServiceVisitStatus::Scheduled->value,
            ])
            ->orderByRaw("CASE status WHEN 'in_progress' THEN 1 WHEN 'arrived' THEN 2 WHEN 'en_route' THEN 3 ELSE 4 END")
            ->orderBy('scheduled_start_at')
            ->get()
            ->groupBy('technician_id');

        return $technicians->map(function (Technician $tech) use ($activeVisitsByTech, $tz, $staleCutoff, $now): array {
            $session = $tech->activeLocationSession;
            $hasValidSession = $session !== null && ($session->expires_at === null || $session->expires_at->gt($now));
            $visit = $session?->serviceVisit ?? $activeVisitsByTech->get($tech->id)?->first();
            $complaint = $visit?->complaint;
            $lastAt = $tech->last_location_at?->copy()->timezone($tz);
            $isStale = $lastAt === null || $lastAt->lt($staleCutoff);

            $trackingStatus = match (true) {
                $hasValidSession && ! $isStale => 'live',
                $hasValidSession && $isStale => 'stale',
                $tech->last_latitude !== null => 'idle_stale',
                default => 'offline',
            };

            return [
                'id' => $tech->id,
                'employee_code' => $tech->employee_code,
                'name' => $tech->user?->name,
                'phone' => $tech->user?->phone,
                'position' => $tech->position?->name,
                'duty_status' => $tech->duty_status?->value,
                'duty_status_label' => $tech->duty_status?->label(),
                'current_location_label' => trim(($tech->district?->name ?? '').($tech->town ? ' / '.$tech->town->name : '')) ?: 'Unassigned Zone',
                'latitude' => $tech->last_latitude !== null ? (float) $tech->last_latitude : null,
                'longitude' => $tech->last_longitude !== null ? (float) $tech->last_longitude : null,
                'accuracy_m' => $tech->last_location_accuracy_m !== null ? (float) $tech->last_location_accuracy_m : null,
                'last_updated_at' => $lastAt?->toIso8601String(),
                'last_updated_human' => $lastAt?->format('d M Y, h:i A') ?? 'Never reported',
                'is_stale' => $isStale,
                'tracking_status' => $trackingStatus,
                'session_id' => $hasValidSession ? $session->id : null,
                'session_type' => $hasValidSession ? $session->session_type : null,
                'assigned_complaint_id' => $complaint?->id,
                'assigned_complaint_number' => $complaint?->complaint_number,
                'assigned_complaint_title' => $complaint?->title,
                'job_status' => $visit?->status?->value,
                'job_status_label' => $visit?->status?->label() ?? 'Idle / Standby',
                'worksite_name' => $visit?->worksite?->site_name,
            ];
        })->filter(function (array $row) use ($filter): bool {
            return match ($filter) {
                'on_duty' => $row['duty_status'] !== TechnicianDutyStatus::OffDuty->value || $row['session_id'] !== null,
                'en_route' => $row['job_status'] === ServiceVisitStatus::EnRoute->value || $row['session_type'] === 'en_route',
                'working' => in_array($row['job_status'], [ServiceVisitStatus::InProgress->value, ServiceVisitStatus::Arrived->value], true)
                    || $row['duty_status'] === TechnicianDutyStatus::Busy->value,
                'stale' => $row['is_stale'],
                default => true,
            };
        })->values();
    }

    /**
     * @return array{expired_sessions: int, pruned_updates: int}
     */
    public function pruneExpiredAndHistorical(): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $now = now($tz);
        $retentionDays = (int) config('service_management.tracking.retention_days', 90);

        $expiredSessions = TechnicianLocationSession::query()
            ->where('status', 'active')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->update([
                'status' => 'expired',
                'ended_at' => $now,
            ]);

        $prunedUpdates = TechnicianLocationUpdate::query()
            ->where('recorded_at', '<', $now->copy()->subDays($retentionDays))
            ->delete();

        return [
            'expired_sessions' => $expiredSessions,
            'pruned_updates' => $prunedUpdates,
        ];
    }
}
