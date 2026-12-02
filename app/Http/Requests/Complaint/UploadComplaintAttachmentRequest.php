<?php

namespace App\Http\Requests\Complaint;

use App\Models\Complaint;
use Illuminate\Foundation\Http\FormRequest;

class UploadComplaintAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $complaint = $this->route('complaint');

        return $complaint instanceof Complaint && ($this->user()?->can('uploadAttachment', $complaint) ?? false);
    }

    public function rules(): array
    {
        $maxKb = (int) config('service_management.storage.max_upload_kb', 10240);
        $mimes = implode(',', config('service_management.storage.allowed_attachment_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4', 'mov']));

        return [
            'attachments' => ['required', 'array', 'min:1', 'max:5'],
            'attachments.*' => ['required', 'file', "mimes:{$mimes}", "max:{$maxKb}"],
        ];
    }
}
