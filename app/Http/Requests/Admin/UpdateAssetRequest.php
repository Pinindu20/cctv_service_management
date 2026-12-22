<?php

namespace App\Http\Requests\Admin;

use App\Enums\AssetStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $assetId = $this->route('asset')?->id;

        return [
            'worksite_id' => ['required', 'integer', 'exists:customer_worksites,id'],
            'asset_tag' => [
                'required',
                'string',
                'max:50',
                Rule::unique('customer_assets', 'asset_tag')->ignore($assetId),
            ],
            'asset_type' => ['required', 'string', 'max:150'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'location_label' => ['nullable', 'string', 'max:150'],
            'installed_at' => ['nullable', 'date'],
            'warranty_expires_at' => [
                'nullable',
                'date',
                Rule::when($this->filled('installed_at'), ['after_or_equal:installed_at']),
            ],
            'status' => ['required', Rule::enum(AssetStatus::class)],
            'specifications' => ['nullable', 'array'],
            'specifications.ip_address' => ['nullable', 'string', 'max:45'],
            'specifications.mac_address' => ['nullable', 'string', 'max:45'],
            'specifications.capacity_or_channels' => ['nullable', 'string', 'max:100'],
            'specifications.firmware_version' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
