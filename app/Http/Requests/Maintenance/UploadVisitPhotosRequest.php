<?php

namespace App\Http\Requests\Maintenance;

use App\Models\ServiceVisit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadVisitPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof ServiceVisit && ($this->user()?->can('execute', $visit) ?? false);
    }

    public function rules(): array
    {
        $maxKb = (int) config('service_management.storage.max_upload_kb', 10240);

        return [
            'photo_category' => ['required', 'string', Rule::in(['before', 'after', 'other'])],
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', "max:{$maxKb}"],
            'caption' => ['nullable', 'string', 'max:255'],
        ];
    }
}
