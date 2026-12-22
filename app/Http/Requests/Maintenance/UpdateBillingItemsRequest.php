<?php

namespace App\Http\Requests\Maintenance;

use App\Models\ServiceReport;
use App\Models\ServiceVisit;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBillingItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('report');
        if (! $report instanceof ServiceReport) {
            $visit = $this->route('visit');
            $report = $visit instanceof ServiceVisit ? $visit->report : null;
        }

        return $report instanceof ServiceReport && ($this->user()?->can('manageBilling', $report) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'materials' => $this->input('materials', []),
            'expenses' => $this->input('expenses', []),
        ]);
    }

    public function rules(): array
    {
        return [
            'materials' => ['present', 'array'],
            'materials.*.id' => ['nullable', 'integer'],
            'materials.*.material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'materials.*.material_name' => ['required_without:materials.*.material_id', 'nullable', 'string', 'min:2', 'max:150'],
            'materials.*.save_to_catalog' => ['sometimes', 'boolean'],
            'materials.*.part_code' => ['nullable', 'string', 'max:60'],
            'materials.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'materials.*.unit' => ['required', 'string', 'max:30'],
            'materials.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'materials.*.notes' => ['nullable', 'string', 'max:255'],

            'expenses' => ['present', 'array'],
            'expenses.*.id' => ['nullable', 'integer'],
            'expenses.*.expense_id' => ['nullable', 'integer', 'exists:expenses,id'],
            'expenses.*.expense_name' => ['required_without:expenses.*.expense_id', 'nullable', 'string', 'min:2', 'max:150'],
            'expenses.*.save_to_catalog' => ['sometimes', 'boolean'],
            'expenses.*.price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'expenses.*.notes' => ['nullable', 'string', 'max:255'],

            'reopen_preview_type' => ['nullable', 'string', 'in:quotation,invoice'],
        ];
    }
}
