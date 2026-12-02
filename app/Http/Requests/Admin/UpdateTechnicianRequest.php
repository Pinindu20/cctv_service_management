<?php

namespace App\Http\Requests\Admin;

use App\Models\Technician;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTechnicianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nic') && is_string($this->input('nic'))) {
            $this->merge(['nic' => strtoupper(trim($this->input('nic')))]);
        }
    }

    public function rules(): array
    {
        /** @var Technician $technician */
        $technician = $this->route('technician');

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($technician->user_id)],
            'nic' => ['required', 'string', 'max:20', Rule::unique('technicians', 'nic')->ignore($technician->id)],
            'phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($technician->user_id)],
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
            'position_id' => ['required', 'integer', Rule::exists('technician_positions', 'id')],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_available_for_dispatch' => ['sometimes', 'boolean'],
        ];
    }
}
