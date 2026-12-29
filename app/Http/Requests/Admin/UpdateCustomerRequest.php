<?php

namespace App\Http\Requests\Admin;

use App\Enums\CustomerType;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && ($this->user()?->can('update', $customer) ?? false);
    }

    public function rules(): array
    {
        /** @var Customer $customer */
        $customer = $this->route('customer');
        $userId = $customer->user_id;
        $minAmount = round((float) ($customer->existing_outstanding_paid ?? 0), 2);

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($userId)],
            'customer_type' => ['required', Rule::enum(CustomerType::class)],
            'company_name' => ['nullable', 'string', 'max:180'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'existing_outstanding_amount' => ['nullable', 'numeric', 'min:'.number_format($minAmount, 2, '.', ''), 'max:999999999.99'],
        ];
    }

    public function messages(): array
    {
        /** @var Customer|null $customer */
        $customer = $this->route('customer');
        $paid = number_format(round((float) ($customer?->existing_outstanding_paid ?? 0), 2), 2);

        return [
            'existing_outstanding_amount.min' => "Existing outstanding amount cannot be less than the amount already paid ({$paid}).",
        ];
    }
}
