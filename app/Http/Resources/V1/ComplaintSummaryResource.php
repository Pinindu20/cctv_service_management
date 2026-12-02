<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComplaintSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'complaint_number' => $this->complaint_number,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->current_status?->value,
            'status_label' => $this->current_status?->label(),
            'source_channel' => $this->source_channel,
            'worksite' => $this->whenLoaded('worksite', fn () => [
                'id' => $this->worksite->id,
                'site_code' => $this->worksite->site_code,
                'site_name' => $this->worksite->site_name,
            ]),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
            ]),
            'service_type' => $this->whenLoaded('serviceType', fn () => [
                'id' => $this->serviceType->id,
                'name' => $this->serviceType->name,
            ]),
            'priority' => $this->whenLoaded('priority', fn () => [
                'id' => $this->priority->id,
                'code' => $this->priority->code,
                'name' => $this->priority->name,
            ]),
            'feedback' => $this->whenLoaded('feedback', fn () => new FeedbackResource($this->feedback)),
            'created_at' => $this->created_at?->copy()->timezone($tz)->toIso8601String(),
            'resolved_at' => $this->resolved_at?->copy()->timezone($tz)->toIso8601String(),
        ];
    }
}
