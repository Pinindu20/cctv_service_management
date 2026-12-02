<?php

namespace App\Services;

use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Models\Technician;
use App\Models\TechnicianServiceArea;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TechnicianServiceAreaService
{
    public function __construct(
        private readonly TechnicianAvailabilityService $availabilityService,
    ) {}

    public function addServiceArea(
        Technician $technician,
        int $districtId,
        ?int $townId = null,
        bool $isPrimary = false
    ): TechnicianServiceArea {
        return DB::transaction(function () use ($technician, $districtId, $townId, $isPrimary): TechnicianServiceArea {
            $existing = TechnicianServiceArea::query()
                ->where('technician_id', $technician->id)
                ->where('district_id', $districtId)
                ->when(
                    $townId === null,
                    fn ($q) => $q->whereNull('town_id'),
                    fn ($q) => $q->where('town_id', $townId)
                )
                ->first();

            if ($isPrimary) {
                $technician->serviceAreas()->update(['is_primary_area' => false]);
            }

            if ($existing) {
                $existing->update(['is_primary_area' => $isPrimary || $existing->is_primary_area]);

                return $existing->fresh(['district', 'town']);
            }

            return $technician->serviceAreas()->create([
                'district_id' => $districtId,
                'town_id' => $townId,
                'is_primary_area' => $isPrimary,
            ])->load(['district', 'town']);
        });
    }

    public function removeServiceArea(TechnicianServiceArea $area): void
    {
        $area->delete();
    }

    /**
     * Suggest and rank approved, active technicians for a given worksite district/town
     * and optional appointment slot.
     *
     * @return Collection<int, array{
     *   technician: Technician,
     *   score: int,
     *   match_reasons: list<string>,
     *   available_for_slot: bool,
     *   unavailability_reason: ?string
     * }>
     */
    public function suggestTechniciansForLocation(
        int $districtId,
        ?int $townId = null,
        ?Carbon $startAt = null,
        ?Carbon $endAt = null
    ): Collection {
        $technicians = Technician::query()
            ->with(['user', 'position', 'district', 'town', 'serviceAreas'])
            ->where('approval_status', TechnicianApprovalStatus::Approved->value)
            ->where('is_available_for_dispatch', true)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->get();

        return $technicians->map(function (Technician $technician) use ($districtId, $townId, $startAt, $endAt): array {
            $score = 0;
            $reasons = [];

            $exactTownArea = $townId
                ? $technician->serviceAreas->first(fn (TechnicianServiceArea $a) => $a->district_id === $districtId && $a->town_id === $townId)
                : null;

            $districtWideArea = $technician->serviceAreas->first(
                fn (TechnicianServiceArea $a) => $a->district_id === $districtId && $a->town_id === null
            );

            $anyDistrictArea = $technician->serviceAreas->first(
                fn (TechnicianServiceArea $a) => $a->district_id === $districtId
            );

            if ($exactTownArea) {
                $score += 100 + ($exactTownArea->is_primary_area ? 20 : 0);
                $reasons[] = 'Serves exact town';
            } elseif ($districtWideArea) {
                $score += 75 + ($districtWideArea->is_primary_area ? 15 : 0);
                $reasons[] = 'Covers entire district';
            } elseif ($anyDistrictArea) {
                $score += 50;
                $reasons[] = 'Covers neighboring town in district';
            }

            if ($townId && $technician->town_id === $townId) {
                $score += 30;
                $reasons[] = 'Based in town';
            } elseif ($technician->district_id === $districtId) {
                $score += 20;
                $reasons[] = 'Based in district';
            }

            $score += match ($technician->duty_status) {
                TechnicianDutyStatus::Available => 25,
                TechnicianDutyStatus::OnBreak => 5,
                TechnicianDutyStatus::Busy => 0,
                default => -10,
            };

            $availableForSlot = true;
            $unavailabilityReason = null;

            if ($startAt && $endAt) {
                $check = $this->availabilityService->evaluateWindowAvailability($technician, $startAt, $endAt);
                $availableForSlot = $check['available'];
                $unavailabilityReason = $check['reason'];
                if ($availableForSlot) {
                    $score += 40;
                }
            }

            return [
                'technician' => $technician,
                'score' => $score,
                'match_reasons' => $reasons,
                'available_for_slot' => $availableForSlot,
                'unavailability_reason' => $unavailabilityReason,
            ];
        })
            ->filter(fn (array $item): bool => count($item['match_reasons']) > 0)
            ->sortByDesc('score')
            ->values();
    }
}
