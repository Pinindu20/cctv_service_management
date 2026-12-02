<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTechnicianServiceAreaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'district_id' => ['required', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'town_id' => [
                'nullable',
                'integer',
                Rule::exists('towns', 'id')
                    ->where('district_id', $this->input('district_id'))
                    ->where('is_active', true),
            ],
            'is_primary_area' => ['sometimes', 'boolean'],
        ];
    }
}
