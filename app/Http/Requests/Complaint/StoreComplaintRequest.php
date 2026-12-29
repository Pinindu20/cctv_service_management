<?php

namespace App\Http\Requests\Complaint;

use App\Enums\ComplaintStatus;
use App\Models\Complaint;
use App\Models\ComplaintPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreComplaintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Complaint::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $description = $this->input('description');
        $normalizedDescription = $description !== null ? trim((string) $description) : null;
        if ($normalizedDescription === '') {
            $normalizedDescription = null;
        }

        $priorityId = $this->input('priority_id');
        if ($priorityId === null || $priorityId === '') {
            $priorityId = ComplaintPriority::defaultNormal()?->id;
        }

        $this->merge([
            'description' => $normalizedDescription,
            'priority_id' => $priorityId,
        ]);
    }

    public function rules(): array
    {
        $maxKb = (int) config('service_management.storage.max_upload_kb', 10240);
        $mimes = implode(',', config('service_management.storage.allowed_attachment_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4', 'mov']));

        return [
            'customer_id' => [
                Rule::requiredIf(fn () => $this->user()?->isAdmin() ?? false),
                'nullable',
                'integer',
                'exists:customers,id',
            ],
            'worksite_id' => ['required', 'integer', 'exists:customer_worksites,id'],
            'category_id' => ['required', 'integer', 'exists:complaint_categories,id'],
            'service_type_id' => [
                'required',
                'integer',
                Rule::exists('complaint_service_types', 'id')->where(
                    fn ($query) => $query->where('category_id', $this->input('category_id'))
                ),
            ],
            'priority_id' => ['nullable', 'integer', 'exists:complaint_priorities,id'],
            'asset_id' => ['nullable', 'integer', 'exists:customer_assets,id'],
            'title' => ['required', 'string', 'min:4', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'source_channel' => ['nullable', 'string', Rule::in(['web_portal', 'flutter_app', 'phone', 'email', 'walk_in'])],
            'is_open_for_acceptance' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', "mimes:{$mimes}", "max:{$maxKb}"],
        ];
    }
}
