<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeedbackResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'complaint_id' => $this->complaint_id,
            'rating' => $this->rating,
            'technician_rating' => $this->technician_rating,
            'service_quality_rating' => $this->service_quality_rating,
            'punctuality_rating' => $this->punctuality_rating,
            'comments' => $this->comments,
            'submitted_at' => $this->submitted_at?->copy()->timezone($tz)->toIso8601String(),
        ];
    }
}
