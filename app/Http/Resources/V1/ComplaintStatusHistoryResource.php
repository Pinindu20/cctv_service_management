<?php

namespace App\Http\Resources\V1;

use App\Enums\ComplaintStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComplaintStatusHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $from = $this->from_status ? ComplaintStatus::tryFrom($this->from_status) : null;
        $to = $this->to_status ? ComplaintStatus::tryFrom($this->to_status) : null;

        return [
            'id' => $this->id,
            'from_status' => $this->from_status,
            'from_status_label' => $from?->label(),
            'to_status' => $this->to_status,
            'to_status_label' => $to?->label(),
            'reason' => $this->reason,
            'metadata' => $this->metadata,
            'changed_by' => $this->whenLoaded('changedBy', fn () => $this->changedBy ? [
                'id' => $this->changedBy->id,
                'name' => $this->changedBy->name,
            ] : null),
            'created_at' => $this->created_at?->copy()->timezone($tz)->toIso8601String(),
        ];
    }
}
