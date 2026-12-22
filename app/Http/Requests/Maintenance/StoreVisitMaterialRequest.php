<?php

namespace App\Http\Requests\Maintenance;

use App\Models\ServiceVisit;
use Illuminate\Foundation\Http\FormRequest;

class StoreVisitMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof ServiceVisit && ($this->user()?->can('execute', $visit) ?? false);
    }

    public function rules(): array
    {
        return [
            'material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'material_name' => ['required_without:material_id', 'nullable', 'string', 'min:2', 'max:150'],
            'save_to_catalog' => ['sometimes', 'boolean'],
            'part_code' => ['nullable', 'string', 'max:60'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'unit' => ['required', 'string', 'max:30'],
            'unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
