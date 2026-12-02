<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComplaintCommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'complaint_id' => $this->complaint_id,
            'body' => $this->body,
            'is_internal' => (bool) $this->is_internal,
            'author' => $this->whenLoaded('author', fn () => [
                'id' => $this->author->id,
                'name' => $this->author->name,
                'role' => $this->author->roleEnum()?->value,
            ]),
            'created_at' => $this->created_at?->copy()->timezone($tz)->toIso8601String(),
        ];
    }
}
