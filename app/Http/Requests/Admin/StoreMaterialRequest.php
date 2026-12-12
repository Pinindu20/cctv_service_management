<?php

namespace App\Http\Requests\Admin;

use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $material = $this->route('material');
        $materialId = $material instanceof Material ? $material->id : $material;

        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:150',
                Rule::unique('materials', 'name')->ignore($materialId),
            ],
            'part_code' => ['nullable', 'string', 'max:60'],
            'default_unit' => ['required', 'string', 'max:30'],
            'default_unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
