<?php

namespace App\Http\Requests\Admin;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $expense = $this->route('expense');
        $expenseId = $expense instanceof Expense ? $expense->id : $expense;

        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:150',
                Rule::unique('expenses', 'name')->ignore($expenseId),
            ],
            'default_price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
