<?php

namespace App\Http\Requests\Technician;

use Illuminate\Foundation\Http\FormRequest;

class StoreSpecialAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ($this->user()->isAdmin() || $this->user()->isTechnician());
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'is_available' => ['required', 'boolean'],
            'start_time' => ['nullable', 'required_if:is_available,1,true', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_if:is_available,1,true', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
