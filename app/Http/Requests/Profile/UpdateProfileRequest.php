<?php

namespace App\Http\Requests\Profile;

use App\Enums\CustomerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $user = $this->user();

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => [
                $user->isAdmin() ? 'nullable' : 'required',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->ignore($user->id),
            ],
        ];

        if ($user->isCustomer()) {
            $rules['customer_type'] = ['sometimes', Rule::enum(CustomerType::class)];
            $rules['company_name'] = ['nullable', 'string', 'max:180'];
            $rules['billing_address'] = ['nullable', 'string', 'max:500'];
        }

        if ($user->isTechnician()) {
            $rules['address'] = ['required', 'string', 'max:500'];
            $rules['district_id'] = ['required', 'integer', Rule::exists('districts', 'id')->where('is_active', true)];
            $rules['town_id'] = [
                'required',
                'integer',
                Rule::exists('towns', 'id')
                    ->where('district_id', $this->input('district_id'))
                    ->where('is_active', true),
            ];
            $rules['registration_number'] = ['nullable', 'string', 'max:60'];
        }

        return $rules;
    }
}
