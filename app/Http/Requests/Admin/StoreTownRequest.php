<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTownRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $townId = $this->route('town')?->id;
        $districtId = $this->input('district_id', $this->route('district')?->id ?? $this->route('town')?->district_id);

        return [
            'district_id' => ['sometimes', 'integer', Rule::exists('districts', 'id')],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('towns', 'name')
                    ->where('district_id', $districtId)
                    ->ignore($townId),
            ],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
