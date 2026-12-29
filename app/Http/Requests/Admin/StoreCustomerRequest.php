<?php

namespace App\Http\Requests\Admin;

use App\Enums\CustomerType;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Customer::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'customer_type' => ['required', Rule::enum(CustomerType::class)],
            'company_name' => ['nullable', 'string', 'max:180'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'existing_outstanding_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
