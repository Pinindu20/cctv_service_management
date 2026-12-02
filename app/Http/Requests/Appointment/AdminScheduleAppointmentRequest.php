<?php

namespace App\Http\Requests\Appointment;

use Illuminate\Foundation\Http\FormRequest;

class AdminScheduleAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'technician_id' => ['required', 'integer', 'exists:technicians,id'],
            'appointment_date' => ['required', 'date'],
            'start_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'end_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'estimated_duration_minutes' => ['nullable', 'integer', 'min:15', 'max:720'],
            'work_plan' => ['required', 'string', 'min:5', 'max:2000'],
            'additional_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
