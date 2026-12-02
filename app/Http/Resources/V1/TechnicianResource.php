<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class TechnicianResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'nic' => $this->nic,
            'address' => $this->address,
            'registration_number' => $this->registration_number,
            'approval_status' => $this->approval_status?->value,
            'approval_status_label' => $this->approval_status?->label(),
            'approved_at' => $this->approved_at?->copy()->timezone($tz)->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'duty_status' => $this->duty_status?->value,
            'is_available_for_dispatch' => $this->is_available_for_dispatch,
            'avatar_url' => $this->user?->avatar_path
                ? Storage::disk(config('service_management.storage.public_disk', 'public'))->url($this->user->avatar_path)
                : null,
            'position' => $this->whenLoaded('position', fn () => [
                'id' => $this->position->id,
                'name' => $this->position->name,
                'code' => $this->position->code,
            ]),
            'district' => $this->whenLoaded('district', fn () => [
                'id' => $this->district->id,
                'name' => $this->district->name,
            ]),
            'town' => $this->whenLoaded('town', fn () => [
                'id' => $this->town->id,
                'name' => $this->town->name,
            ]),
            'service_areas' => $this->whenLoaded('serviceAreas', fn () => $this->serviceAreas->map(fn ($area) => [
                'id' => $area->id,
                'district' => $area->district ? ['id' => $area->district->id, 'name' => $area->district->name] : null,
                'town' => $area->town ? ['id' => $area->town->id, 'name' => $area->town->name] : null,
                'is_primary_area' => $area->is_primary_area,
            ])),
            'last_location' => $this->last_latitude !== null && $this->last_longitude !== null ? [
                'latitude' => (float) $this->last_latitude,
                'longitude' => (float) $this->last_longitude,
                'accuracy_m' => $this->last_location_accuracy_m !== null ? (float) $this->last_location_accuracy_m : null,
                'updated_at' => $this->last_location_at?->copy()->timezone($tz)->toIso8601String(),
            ] : null,
        ];
    }
}
