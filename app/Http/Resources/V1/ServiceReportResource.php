<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $visit = $this->serviceVisit;
        $complaint = $visit?->complaint;
        $customer = $complaint?->customer;
        $worksite = $visit?->worksite;

        return [
            'id' => $this->id,
            'report_number' => $this->report_number,
            'service_visit_id' => $this->service_visit_id,
            'visit_number' => $visit?->visit_number,
            'complaint_number' => $complaint?->complaint_number,
            'customer' => $customer ? [
                'id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'name' => $customer->user?->name,
                'phone' => $customer->user?->phone,
            ] : null,
            'worksite' => $worksite ? [
                'id' => $worksite->id,
                'site_code' => $worksite->site_code,
                'site_name' => $worksite->site_name,
                'address_line' => $worksite->address_line_1,
                'district' => $worksite->district?->name,
                'town' => $worksite->town?->name,
            ] : null,
            'technician' => [
                'id' => $this->technician_id,
                'name' => $this->technician_name_snapshot,
                'employee_code' => $this->technician?->employee_code,
            ],
            'visit_date' => $visit?->scheduled_start_at?->copy()->timezone($tz)->toDateString(),
            'arrival_time' => $visit?->arrived_at?->copy()->timezone($tz)->toIso8601String(),
            'start_time' => $visit?->started_at?->copy()->timezone($tz)->toIso8601String(),
            'completion_time' => $visit?->completed_at?->copy()->timezone($tz)->toIso8601String(),
            'problem_description' => $this->problem_description,
            'diagnosis' => $this->diagnosis,
            'work_performed' => $this->work_performed,
            'problems_identified' => $this->problems_identified,
            'replaced_equipment' => $this->replaced_equipment,
            'recommendations' => $this->recommendations,
            'additional_notes' => $this->additional_notes,
            'resolution_outcome' => $this->resolution_outcome,
            'requires_follow_up' => (bool) $this->requires_follow_up,
            'customer_representative_name' => $this->customer_representative_name,
            'customer_representative_phone' => $this->customer_representative_phone,
            'has_customer_signature' => $this->customer_signature_path !== null,
            'signed_at' => $this->signed_at?->copy()->timezone($tz)->toIso8601String(),
            'submitted_at' => $this->submitted_at?->copy()->timezone($tz)->toIso8601String(),
            'pdf_download_url' => route('api.v1.reports.pdf', $this->id),
            'billing_document_type' => $this->resolvedDocumentType(),
            'billing_document_number' => $this->resolvedDocumentType() ? $this->documentNumberFor($this->resolvedDocumentType()) : null,
            'billing_document_label' => $this->billingDocumentLabel(),
            'billing_document_generated_at' => $this->resolvedDocumentType()
                ? $this->documentGeneratedAtFor($this->resolvedDocumentType())?->copy()->timezone($tz)->toIso8601String()
                : null,
            'billing_document_pdf_url' => $this->hasBillingDocument()
                ? route('api.v1.reports.billing-document.pdf', ['report' => $this->id, 'type' => $this->resolvedDocumentType()])
                : null,
            'has_quotation' => $this->hasQuotation(),
            'quotation_number' => $this->resolvedQuotationNumber(),
            'quotation_generated_at' => $this->hasQuotation()
                ? $this->documentGeneratedAtFor('quotation')?->copy()->timezone($tz)->toIso8601String()
                : null,
            'quotation_pdf_url' => $this->hasQuotation()
                ? route('api.v1.reports.billing-document.pdf', ['report' => $this->id, 'type' => 'quotation'])
                : null,
            'has_invoice' => $this->hasInvoice(),
            'invoice_number' => $this->resolvedInvoiceNumber(),
            'invoice_generated_at' => $this->hasInvoice()
                ? $this->documentGeneratedAtFor('invoice')?->copy()->timezone($tz)->toIso8601String()
                : null,
            'invoice_pdf_url' => $this->hasInvoice()
                ? route('api.v1.reports.billing-document.pdf', ['report' => $this->id, 'type' => 'invoice'])
                : null,
            'materials_total' => $this->whenLoaded('materials', fn () => $this->materialsTotal()),
            'expenses_total' => $this->whenLoaded('expenses', fn () => $this->expensesTotal()),
            'grand_total' => ($this->relationLoaded('materials') && $this->relationLoaded('expenses'))
                ? $this->grandTotal()
                : null,
            'before_images' => $this->whenLoaded('attachments', fn () => $this->attachments
                ->where('photo_category', 'before')
                ->values()
                ->map(fn ($photo) => [
                    'id' => $photo->id,
                    'original_name' => $photo->original_name,
                    'caption' => $photo->caption,
                    'download_url' => route('api.v1.reports.photos.download', ['report' => $this->id, 'attachment' => $photo->id]),
                ])),
            'after_images' => $this->whenLoaded('attachments', fn () => $this->attachments
                ->where('photo_category', 'after')
                ->values()
                ->map(fn ($photo) => [
                    'id' => $photo->id,
                    'original_name' => $photo->original_name,
                    'caption' => $photo->caption,
                    'download_url' => route('api.v1.reports.photos.download', ['report' => $this->id, 'attachment' => $photo->id]),
                ])),
            'used_materials' => $this->whenLoaded('materials', fn () => $this->materials->map(fn ($m) => [
                'id' => $m->id,
                'material_id' => $m->material_id,
                'material_name' => $m->material_name,
                'part_code' => $m->part_code,
                'quantity' => (float) $m->quantity,
                'unit' => $m->unit,
                'unit_cost' => $m->unit_cost !== null ? (float) $m->unit_cost : null,
                'notes' => $m->notes,
            ])),
            'expenses' => $this->whenLoaded('expenses', fn () => $this->expenses->map(fn ($e) => [
                'id' => $e->id,
                'expense_id' => $e->expense_id,
                'expense_name' => $e->expense_name,
                'price' => (float) $e->price,
                'notes' => $e->notes,
            ])),
        ];
    }
}
