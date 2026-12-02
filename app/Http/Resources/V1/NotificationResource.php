<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'type' => class_basename($this->type),
            'data' => $this->data,
            'read' => $this->read_at !== null,
            'read_at' => $this->read_at?->copy()->timezone($tz)->toIso8601String(),
            'created_at' => $this->created_at?->copy()->timezone($tz)->toIso8601String(),
        ];
    }
}
