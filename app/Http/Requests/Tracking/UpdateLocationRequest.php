<?php

namespace App\Http\Requests\Tracking;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLocationRequest extends FormRequest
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
        $maxBatch = (int) config('service_management.tracking.batch_max_points', 50);

        return [
            'location_session_id' => ['required', 'integer', 'exists:technician_location_sessions,id'],
            'latitude' => ['required_without:points', 'numeric', 'between:-90,90'],
            'longitude' => ['required_without:points', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'speed_mps' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'heading_deg' => ['nullable', 'numeric', 'between:0,360'],
            'altitude_m' => ['nullable', 'numeric', 'between:-500,10000'],
            'battery_percentage' => ['nullable', 'integer', 'between:0,100'],
            'is_mocked' => ['nullable', 'boolean'],
            'recorded_at' => ['nullable', 'date'],
            'points' => ['nullable', 'array', 'min:1', "max:{$maxBatch}"],
            'points.*.latitude' => ['required_with:points', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required_with:points', 'numeric', 'between:-180,180'],
            'points.*.accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'points.*.speed_mps' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'points.*.heading_deg' => ['nullable', 'numeric', 'between:0,360'],
            'points.*.altitude_m' => ['nullable', 'numeric', 'between:-500,10000'],
            'points.*.battery_percentage' => ['nullable', 'integer', 'between:0,100'],
            'points.*.is_mocked' => ['nullable', 'boolean'],
            'points.*.recorded_at' => ['required_with:points', 'date'],
        ];
    }
}
