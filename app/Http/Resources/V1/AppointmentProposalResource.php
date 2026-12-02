<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentProposalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'complaint_id' => $this->complaint_id,
            'attempt_number' => $this->attempt_number,
            'is_admin_intervention' => (bool) $this->is_admin_intervention,
            'appointment_date' => $this->appointment_date?->format('Y-m-d'),
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'proposed_start_at' => $this->proposed_start_at?->copy()->timezone($tz)->toIso8601String(),
            'proposed_end_at' => $this->proposed_end_at?->copy()->timezone($tz)->toIso8601String(),
            'estimated_duration_minutes' => $this->estimated_duration_minutes,
            'work_plan' => $this->work_plan,
            'additional_notes' => $this->additional_notes,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'rejection_reason' => $this->rejection_reason,
            'responded_at' => $this->responded_at?->copy()->timezone($tz)->toIso8601String(),
            'service_visit_id' => $this->service_visit_id,
            'technician' => $this->whenLoaded('technician', fn () => [
                'id' => $this->technician->id,
                'employee_code' => $this->technician->employee_code,
                'name' => $this->technician->user?->name,
            ]),
            'proposed_by' => $this->whenLoaded('proposedBy', fn () => [
                'id' => $this->proposedBy->id,
                'name' => $this->proposedBy->name,
            ]),
        ];
    }
}
