<?php

namespace App\Http\Requests\Maintenance;

use App\Models\ServiceVisit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitServiceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof ServiceVisit && ($this->user()?->can('execute', $visit) ?? false);
    }

    public function rules(): array
    {
        $maxKb = (int) config('service_management.storage.max_upload_kb', 10240);

        return [
            'problem_description' => ['nullable', 'string', 'max:3000'],
            'diagnosis' => ['nullable', 'string', 'max:3000'],
            'work_performed' => ['required', 'string', 'min:5', 'max:5000'],
            'problems_identified' => ['nullable', 'string', 'max:3000'],
            'replaced_equipment' => ['nullable', 'string', 'max:3000'],
            'recommendations' => ['nullable', 'string', 'max:3000'],
            'additional_notes' => ['nullable', 'string', 'max:3000'],
            'resolution_outcome' => ['required', 'string', Rule::in(['resolved', 'partially_resolved', 'parts_required', 'escalated', 'unresolvable'])],
            'requires_follow_up' => ['nullable', 'boolean'],
            'customer_representative_name' => ['nullable', 'string', 'max:150'],
            'customer_representative_phone' => ['nullable', 'string', 'max:20'],
            'customer_signature' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'customer_signature_data' => ['nullable', 'string'],
            'before_photos' => ['nullable', 'array', 'max:10'],
            'before_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', "max:{$maxKb}"],
            'after_photos' => ['nullable', 'array', 'max:10'],
            'after_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', "max:{$maxKb}"],
            'materials' => ['nullable', 'array', 'max:30'],
            'materials.*.material_name' => ['required_with:materials', 'string', 'max:150'],
            'materials.*.part_code' => ['nullable', 'string', 'max:60'],
            'materials.*.quantity' => ['nullable', 'numeric', 'min:0.01', 'max:9999'],
            'materials.*.unit' => ['nullable', 'string', 'max:30'],
            'materials.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'materials.*.notes' => ['nullable', 'string', 'max:255'],
            'expenses' => ['nullable', 'array', 'max:30'],
            'expenses.*.expense_name' => ['required_with:expenses', 'string', 'max:150'],
            'expenses.*.price' => ['required_with:expenses', 'numeric', 'min:0', 'max:9999999.99'],
            'expenses.*.notes' => ['nullable', 'string', 'max:255'],
            'billing_document_type' => ['nullable', 'string', Rule::in(['quotation', 'invoice', 'skip'])],
            'check_out_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'check_out_longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
