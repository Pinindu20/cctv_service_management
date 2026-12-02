<?php

namespace App\Http\Requests\Tracking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartTrackingSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->isTechnician()
            && $user->is_active
            && $user->technicianProfile !== null
            && $user->technicianProfile->isApproved();
    }

    public function rules(): array
    {
        return [
            'service_visit_id' => ['nullable', 'integer', 'exists:service_visits,id'],
            'session_type' => ['required', 'string', Rule::in(['shift', 'en_route', 'on_site'])],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'speed_mps' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'heading_deg' => ['nullable', 'numeric', 'between:0,360'],
            'device_platform' => ['nullable', 'string', 'max:30'],
            'app_version' => ['nullable', 'string', 'max:30'],
        ];
    }
}
