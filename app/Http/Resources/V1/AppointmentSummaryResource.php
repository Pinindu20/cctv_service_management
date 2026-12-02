<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'visit_number' => $this->visit_number,
            'visit_type' => $this->visit_type,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'scheduled_start_at' => $this->scheduled_start_at?->copy()->timezone($tz)->toIso8601String(),
            'scheduled_end_at' => $this->scheduled_end_at?->copy()->timezone($tz)->toIso8601String(),
            'completed_at' => $this->completed_at?->copy()->timezone($tz)->toIso8601String(),
            'worksite' => $this->whenLoaded('worksite', fn () => [
                'id' => $this->worksite->id,
                'site_code' => $this->worksite->site_code,
                'site_name' => $this->worksite->site_name,
            ]),
            'technician' => $this->whenLoaded('technician', fn () => [
                'id' => $this->technician->id,
                'employee_code' => $this->technician->employee_code,
                'name' => $this->technician->user?->name,
            ]),
            'complaint_number' => $this->whenLoaded('complaint', fn () => $this->complaint?->complaint_number),
            'report' => $this->whenLoaded('report', fn () => $this->report ? [
                'id' => $this->report->id,
                'report_number' => $this->report->report_number,
                'resolution_outcome' => $this->report->resolution_outcome,
                'work_performed' => $this->report->work_performed,
                'pdf_download_url' => route('api.v1.reports.pdf', $this->report->id),
            ] : null),
        ];
    }
}
