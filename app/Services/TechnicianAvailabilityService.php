<?php

namespace App\Services;

use App\Enums\ServiceVisitStatus;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\TechnicianAvailability;
use App\Models\TechnicianLeave;
use App\Models\TechnicianSpecialAvailability;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TechnicianAvailabilityService
{
    /**
     * Save recurring weekly schedule (days 0..6).
     *
     * @param  array<int, array{day_of_week: int, is_working_day: bool, start_time: string, end_time: string}>  $days
     */
    public function saveWeeklySchedule(Technician $technician, array $days): Collection
    {
        return DB::transaction(function () use ($technician, $days): Collection {
            foreach ($days as $day) {
                $isWorking = (bool) ($day['is_working_day'] ?? false);
                $startTime = $day['start_time'] ?? '08:30';
                $endTime = $day['end_time'] ?? '17:30';

                if ($isWorking && $endTime <= $startTime) {
                    throw new DomainException(
                        'End time must be after start time for working days.',
                        'INVALID_AVAILABILITY_WINDOW',
                        422
                    );
                }

                TechnicianAvailability::query()->updateOrCreate(
                    [
                        'technician_id' => $technician->id,
                        'day_of_week' => (int) $day['day_of_week'],
                    ],
                    [
                        'start_time' => strlen($startTime) === 5 ? $startTime.':00' : $startTime,
                        'end_time' => strlen($endTime) === 5 ? $endTime.':00' : $endTime,
                        'is_working_day' => $isWorking,
                    ]
                );
            }

            return $technician->availabilities()->orderBy('day_of_week')->get();
        });
    }

    public function requestLeave(Technician $technician, array $data): TechnicianLeave
    {
        $startDate = Carbon::parse($data['start_date'])->toDateString();
        $endDate = Carbon::parse($data['end_date'])->toDateString();

        $overlapExists = $technician->leaves()
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->exists();

        if ($overlapExists) {
            throw new DomainException(
                'You already have a pending or approved leave overlapping these dates.',
                'LEAVE_OVERLAP',
                422
            );
        }

        return $technician->leaves()->create([
            'leave_type' => $data['leave_type'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $data['auto_approve'] ?? false ? 'approved' : 'pending',
            'reason' => $data['reason'] ?? null,
        ]);
    }

    public function approveLeave(TechnicianLeave $leave, User $admin): TechnicianLeave
    {
        $leave->update([
            'status' => 'approved',
            'approved_by_user_id' => $admin->id,
            'approved_at' => now(),
        ]);

        return $leave->fresh();
    }

    public function rejectLeave(TechnicianLeave $leave, User $admin): TechnicianLeave
    {
        $leave->update([
            'status' => 'rejected',
            'approved_by_user_id' => $admin->id,
            'approved_at' => null,
        ]);

        return $leave->fresh();
    }

    public function cancelLeave(TechnicianLeave $leave): TechnicianLeave
    {
        $leave->update(['status' => 'cancelled']);

        return $leave->fresh();
    }

    public function saveSpecialAvailability(Technician $technician, array $data): TechnicianSpecialAvailability
    {
        $isAvailable = (bool) ($data['is_available'] ?? true);
        $startTime = $data['start_time'] ?? null;
        $endTime = $data['end_time'] ?? null;

        if ($isAvailable && (! $startTime || ! $endTime || $endTime <= $startTime)) {
            throw new DomainException(
                'Special availability requires valid start and end times.',
                'INVALID_SPECIAL_AVAILABILITY',
                422
            );
        }

        return TechnicianSpecialAvailability::query()->updateOrCreate(
            [
                'technician_id' => $technician->id,
                'date' => Carbon::parse($data['date'])->toDateString(),
            ],
            [
                'is_available' => $isAvailable,
                'start_time' => $isAvailable ? (strlen($startTime) === 5 ? $startTime.':00' : $startTime) : null,
                'end_time' => $isAvailable ? (strlen($endTime) === 5 ? $endTime.':00' : $endTime) : null,
                'notes' => $data['notes'] ?? null,
            ]
        );
    }

    public function deleteSpecialAvailability(TechnicianSpecialAvailability $special): void
    {
        $special->delete();
    }

    /**
     * Evaluate whether a technician is available for a given UTC/App window without appointment overlaps.
     *
     * @return array{available: bool, reason: ?string}
     */
    public function evaluateWindowAvailability(
        Technician $technician,
        Carbon $startAt,
        Carbon $endAt,
        ?int $ignoreVisitId = null
    ): array {
        if ($endAt->lessThanOrEqualTo($startAt)) {
            return ['available' => false, 'reason' => 'End time must be after start time.'];
        }

        if (! $technician->user?->is_active || ! $technician->isApproved() || ! $technician->is_available_for_dispatch) {
            return ['available' => false, 'reason' => 'Technician is inactive, unapproved, or disabled for dispatch.'];
        }

        $tz = config('app.timezone', 'Asia/Colombo');
        $localStart = $startAt->copy()->timezone($tz);
        $localEnd = $endAt->copy()->timezone($tz);
        $dateString = $localStart->toDateString();

        // 1. Check approved leave
        $onLeave = $technician->leaves()
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $localEnd->toDateString())
            ->whereDate('end_date', '>=', $dateString)
            ->exists();

        if ($onLeave) {
            return ['available' => false, 'reason' => 'Technician has an approved leave on this date.'];
        }

        // 2. Check date-specific special availability override
        $special = $technician->specialAvailabilities()
            ->whereDate('date', $dateString)
            ->first();

        $startTimeStr = $localStart->format('H:i:s');
        $endTimeStr = $localEnd->format('H:i:s');

        if ($special) {
            if (! $special->is_available) {
                return ['available' => false, 'reason' => 'Technician marked this date unavailable (special schedule).'];
            }

            if ($special->start_time && $special->end_time && ($startTimeStr < $special->start_time || $endTimeStr > $special->end_time)) {
                return ['available' => false, 'reason' => 'Selected time falls outside technician special availability hours.'];
            }
        } else {
            // 3. Check recurring weekly schedule (if configured)
            $weeklyCount = $technician->availabilities()->count();
            if ($weeklyCount > 0) {
                $daySchedule = $technician->availabilities()
                    ->where('day_of_week', $localStart->dayOfWeek)
                    ->first();

                if (! $daySchedule || ! $daySchedule->is_working_day) {
                    return ['available' => false, 'reason' => 'Technician is marked unavailable on this weekday.'];
                }

                if ($startTimeStr < $daySchedule->start_time || $endTimeStr > $daySchedule->end_time) {
                    return ['available' => false, 'reason' => 'Selected time falls outside technician working hours.'];
                }
            }
        }

        // 4. Prevent overlapping active appointments
        $hasOverlap = ServiceVisit::query()
            ->where('technician_id', $technician->id)
            ->whereIn('status', [
                ServiceVisitStatus::Scheduled->value,
                ServiceVisitStatus::EnRoute->value,
                ServiceVisitStatus::Arrived->value,
                ServiceVisitStatus::InProgress->value,
            ])
            ->when($ignoreVisitId !== null, fn ($q) => $q->where('id', '!=', $ignoreVisitId))
            ->where('scheduled_start_at', '<', $localEnd->format('Y-m-d H:i:s'))
            ->where('scheduled_end_at', '>', $localStart->format('Y-m-d H:i:s'))
            ->exists();

        if ($hasOverlap) {
            return ['available' => false, 'reason' => 'Technician already has an overlapping appointment during this time window.'];
        }

        return ['available' => true, 'reason' => null];
    }

    public function assertAvailableForAppointment(
        Technician $technician,
        Carbon $startAt,
        Carbon $endAt,
        ?int $ignoreVisitId = null
    ): void {
        $result = $this->evaluateWindowAvailability($technician, $startAt, $endAt, $ignoreVisitId);

        if (! $result['available']) {
            throw new DomainException(
                $result['reason'] ?? 'Technician is not available for the requested slot.',
                'APPOINTMENT_CONFLICT',
                422
            );
        }
    }
}
