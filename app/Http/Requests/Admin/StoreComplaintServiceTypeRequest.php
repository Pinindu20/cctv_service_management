<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreComplaintServiceTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $serviceTypeId = $this->route('serviceType')?->id;

        return [
            'category_id' => ['required', 'integer', 'exists:complaint_categories,id'],
            'name' => [
                'required',
                'string',
                'min:2',
                'max:120',
                Rule::unique('complaint_service_types', 'name')
                    ->where(fn ($query) => $query->where('category_id', $this->input('category_id')))
                    ->ignore($serviceTypeId),
            ],
            'estimated_duration_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'default_sla_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
