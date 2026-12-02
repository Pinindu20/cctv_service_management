<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDistrictRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $districtId = $this->route('district')?->id;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('districts', 'name')->ignore($districtId)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('districts', 'code')->ignore($districtId)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
