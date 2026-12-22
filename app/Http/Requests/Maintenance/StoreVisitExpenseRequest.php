<?php

namespace App\Http\Requests\Maintenance;

use App\Models\ServiceVisit;
use Illuminate\Foundation\Http\FormRequest;

class StoreVisitExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof ServiceVisit && ($this->user()?->can('execute', $visit) ?? false);
    }

    public function rules(): array
    {
        return [
            'expense_id' => ['nullable', 'integer', 'exists:expenses,id'],
            'expense_name' => ['required_without:expense_id', 'nullable', 'string', 'min:2', 'max:150'],
            'save_to_catalog' => ['sometimes', 'boolean'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
