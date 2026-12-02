<?php

namespace App\Http\Requests\Maintenance;

use App\Models\Complaint;
use Illuminate\Foundation\Http\FormRequest;

class RequestInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $complaint = $this->route('complaint');

        return $complaint instanceof Complaint && ($this->user()?->can('updateStatus', $complaint) ?? false);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
