<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTechnicianPositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $positionId = $this->route('position')?->id;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('technician_positions', 'name')->ignore($positionId)],
            'code' => ['required', 'string', 'max:30', Rule::unique('technician_positions', 'code')->ignore($positionId)],
            'level' => ['required', 'integer', 'between:1,5'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
