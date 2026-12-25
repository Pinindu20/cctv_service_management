<?php

namespace App\Http\Requests\Technician;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDirectBillingDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->isTechnician()
            && ($user->technicianProfile?->isApproved() ?? false);
    }

    protected function prepareForValidation(): void
    {
        $rawMaterials = $this->input('materials', []);
        $rawExpenses = $this->input('expenses', []);

        $materials = is_array($rawMaterials)
            ? array_values(array_filter($rawMaterials, function ($row): bool {
                if (! is_array($row)) {
                    return false;
                }

                return ! empty($row['material_id']) || trim((string) ($row['material_name'] ?? '')) !== '';
            }))
            : [];

        $expenses = is_array($rawExpenses)
            ? array_values(array_filter($rawExpenses, function ($row): bool {
                if (! is_array($row)) {
                    return false;
                }

                return ! empty($row['expense_id']) || trim((string) ($row['expense_name'] ?? '')) !== '';
            }))
            : [];

        $this->merge([
            'customer_mode' => strtolower(trim((string) $this->input('customer_mode', 'walk_in'))),
            'materials' => $materials,
            'expenses' => $expenses,
        ]);
    }

    public function rules(): array
    {
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'document_type' => [$isUpdate ? 'nullable' : 'required', 'string', 'in:quotation,invoice'],
            'customer_mode' => ['required', 'string', 'in:walk_in,existing'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id', 'required_if:customer_mode,existing'],
            'worksite_id' => ['nullable', 'integer', 'exists:customer_worksites,id'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_address' => ['nullable', 'string', 'max:500'],
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],

            'materials' => ['present', 'array'],
            'materials.*.material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'materials.*.material_name' => ['required_without:materials.*.material_id', 'nullable', 'string', 'min:2', 'max:150'],
            'materials.*.part_code' => ['nullable', 'string', 'max:60'],
            'materials.*.save_to_catalog' => ['sometimes', 'boolean'],
            'materials.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'materials.*.unit' => ['required', 'string', 'max:30'],
            'materials.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'materials.*.notes' => ['nullable', 'string', 'max:255'],

            'expenses' => ['present', 'array'],
            'expenses.*.expense_id' => ['nullable', 'integer', 'exists:expenses,id'],
            'expenses.*.expense_name' => ['required_without:expenses.*.expense_id', 'nullable', 'string', 'min:2', 'max:150'],
            'expenses.*.save_to_catalog' => ['sometimes', 'boolean'],
            'expenses.*.price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'expenses.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $materials = $this->input('materials', []);
            $expenses = $this->input('expenses', []);

            if (empty($materials) && empty($expenses)) {
                $validator->errors()->add(
                    'materials',
                    'Add at least one material or service charge / expense item.'
                );
            }
        });
    }
}
