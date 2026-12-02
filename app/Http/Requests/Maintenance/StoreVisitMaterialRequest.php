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
            'material_name' => ['required', 'string', 'min:2', 'max:150'],
            'part_code' => ['nullable', 'string', 'max:60'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'unit' => ['required', 'string', 'max:30'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
