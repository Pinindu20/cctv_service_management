<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComplaintResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $isCustomer = $request->user()?->isCustomer() ?? false;

        return [
            'id' => $this->id,
            'complaint_number' => $this->complaint_number,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->current_status?->value,
            'status_label' => $this->current_status?->label(),
            'is_open_for_acceptance' => (bool) $this->is_open_for_acceptance,
            'source_channel' => $this->source_channel,
            'cancellation_reason' => $this->cancellation_reason,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'customer_code' => $this->customer->customer_code,
                'name' => $this->customer->user?->name,
                'phone' => $this->customer->user?->phone,
            ]),
            'worksite' => $this->whenLoaded('worksite', fn () => [
                'id' => $this->worksite->id,
                'site_code' => $this->worksite->site_code,
                'site_name' => $this->worksite->site_name,
                'address_line' => $this->worksite->address_line_1,
                'contact_number' => $this->worksite->contact_number,
                'latitude' => $this->worksite->latitude !== null ? (float) $this->worksite->latitude : null,
                'longitude' => $this->worksite->longitude !== null ? (float) $this->worksite->longitude : null,
                'district' => $this->worksite->district?->name,
                'town' => $this->worksite->town?->name,
            ]),
            'asset' => $this->whenLoaded('asset', fn () => $this->asset ? [
                'id' => $this->asset->id,
                'asset_tag' => $this->asset->asset_tag,
                'asset_type' => $this->asset->asset_type,
                'brand' => $this->asset->brand,
                'model' => $this->asset->model,
            ] : null),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ]),
            'service_type' => $this->whenLoaded('serviceType', fn () => [
                'id' => $this->serviceType->id,
                'name' => $this->serviceType->name,
                'estimated_duration_minutes' => $this->serviceType->estimated_duration_minutes,
            ]),
            'priority' => $this->whenLoaded('priority', fn () => [
                'id' => $this->priority->id,
                'code' => $this->priority->code,
                'name' => $this->priority->name,
                'color_hex' => $this->priority->color_hex,
            ]),
            'assigned_technician' => $this->whenLoaded('activeAssignment', function () use ($tz) {
                $assignment = $this->activeAssignment;
                if (! $assignment || ! $assignment->technician) {
                    return null;
                }

                $tech = $assignment->technician;

                return [
                    'assignment_id' => $assignment->id,
                    'technician_id' => $tech->id,
                    'technician_code' => $tech->employee_code,
                    'name' => $tech->user?->name,
                    'phone' => $tech->user?->phone,
                    'position' => $tech->position?->name,
                    'assigned_at' => $assignment->assigned_at?->copy()->timezone($tz)->toIso8601String(),
                ];
            }),
            'attachments' => ComplaintAttachmentResource::collection($this->whenLoaded('attachments')),
            'appointment_proposals' => AppointmentProposalResource::collection($this->whenLoaded('appointmentProposals')),
            'service_visits' => AppointmentSummaryResource::collection($this->whenLoaded('serviceVisits')),
            'status_histories' => ComplaintStatusHistoryResource::collection($this->whenLoaded('statusHistories')),
            'comments' => $this->whenLoaded('comments', function () use ($isCustomer) {
                $items = $isCustomer
                    ? $this->comments->where('is_internal', false)->values()
                    : $this->comments;

                return ComplaintCommentResource::collection($items);
            }),
            'feedback' => $this->whenLoaded('feedback', fn () => new FeedbackResource($this->feedback)),
            'sla_due_at' => $this->sla_due_at?->copy()->timezone($tz)->toIso8601String(),
            'completed_at' => $this->completed_at?->copy()->timezone($tz)->toIso8601String(),
            'resolved_at' => $this->resolved_at?->copy()->timezone($tz)->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->copy()->timezone($tz)->toIso8601String(),
            'reopened_at' => $this->reopened_at?->copy()->timezone($tz)->toIso8601String(),
            'created_at' => $this->created_at?->copy()->timezone($tz)->toIso8601String(),
        ];
    }
}
