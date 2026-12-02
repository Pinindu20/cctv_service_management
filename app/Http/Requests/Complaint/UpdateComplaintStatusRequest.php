<?php

namespace App\Http\Requests\Complaint;

use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateComplaintStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $complaint = $this->route('complaint');

        return $complaint instanceof Complaint && ($this->user()?->can('updateStatus', $complaint) ?? false);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::enum(ComplaintStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
