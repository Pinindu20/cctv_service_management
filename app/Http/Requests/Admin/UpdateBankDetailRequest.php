<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBankDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'account_number' => trim((string) $this->input('account_number', '')),
            'account_holder_name' => trim((string) $this->input('account_holder_name', '')),
        ]);
    }

    public function rules(): array
    {
        $bankDetail = $this->route('bankDetail');

        return [
            'bank_id' => ['required', 'integer', Rule::exists('banks', 'id')],
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where('bank_id', $this->input('bank_id')),
            ],
            'account_number' => [
                'required',
                'string',
                'min:4',
                'max:60',
                Rule::unique('bank_details', 'account_number')
                    ->where('bank_id', $this->input('bank_id'))
                    ->ignore($bankDetail?->id),
            ],
            'account_holder_name' => ['required', 'string', 'min:2', 'max:180'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'branch_id.exists' => 'The selected branch does not belong to the selected bank.',
            'account_number.unique' => 'This account number is already registered for the selected bank.',
        ];
    }
}
