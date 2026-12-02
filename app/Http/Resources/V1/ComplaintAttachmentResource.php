<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComplaintAttachmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $this->id,
            'complaint_id' => $this->complaint_id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'attachment_type' => $this->attachment_type,
            'file_size_bytes' => $this->file_size_bytes,
            'human_size' => $this->humanSize(),
            'uploaded_by' => $this->whenLoaded('uploadedBy', fn () => [
                'id' => $this->uploadedBy->id,
                'name' => $this->uploadedBy->name,
            ]),
            'download_url' => route('api.v1.complaints.attachments.download', [
                'complaint' => $this->complaint_id,
                'attachment' => $this->id,
            ]),
            'created_at' => $this->created_at?->copy()->timezone($tz)->toIso8601String(),
        ];
    }
}
