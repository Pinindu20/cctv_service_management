<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterTechnicianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nic') && is_string($this->input('nic'))) {
            $this->merge(['nic' => strtoupper(trim($this->input('nic')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
            'nic' => ['required', 'string', 'max:20', 'unique:technicians,nic'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'address' => ['required', 'string', 'max:500'],
            'district_id' => ['required', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'town_id' => [
                'required',
                'integer',
                Rule::exists('towns', 'id')
                    ->where('district_id', $this->input('district_id'))
                    ->where('is_active', true),
            ],
            'registration_number' => ['nullable', 'string', 'max:60'],
            'position_id' => ['required', 'integer', Rule::exists('technician_positions', 'id')->where('is_active', true)],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'device_name' => ['sometimes', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'town_id.exists' => 'The selected town does not belong to the chosen district.',
        ];
    }
}
