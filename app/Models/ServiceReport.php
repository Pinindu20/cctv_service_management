<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceReport extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'report_number',
        'service_visit_id',
        'technician_id',
        'technician_name_snapshot',
        'problem_description',
        'diagnosis',
        'work_performed',
        'problems_identified',
        'replaced_equipment',
        'recommendations',
        'additional_notes',
        'resolution_outcome',
        'requires_follow_up',
        'customer_representative_name',
        'customer_representative_phone',
        'customer_signature_path',
        'signed_at',
        'submitted_at',
        'billing_document_type',
        'billing_document_number',
        'billing_document_generated_at',
        'quotation_number',
        'quotation_generated_at',
        'invoice_number',
        'invoice_generated_at',
    ];

    protected function casts(): array
    {
        return [
            'requires_follow_up' => 'boolean',
            'signed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'billing_document_generated_at' => 'datetime',
            'quotation_generated_at' => 'datetime',
            'invoice_generated_at' => 'datetime',
        ];
    }

    public function serviceVisit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ServiceReportAttachment::class, 'service_report_id')->orderBy('created_at');
    }

    public function beforePhotos(): HasMany
    {
        return $this->attachments()->where('photo_category', 'before');
    }

    public function afterPhotos(): HasMany
    {
        return $this->attachments()->where('photo_category', 'after');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ServiceReportMaterial::class, 'service_report_id')->orderBy('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ServiceReportExpense::class, 'service_report_id')->orderBy('id');
    }

    public function customerInvoice(): HasOne
    {
        return $this->hasOne(CustomerInvoice::class, 'service_report_id');
    }

    public function hasQuotation(): bool
    {
        return $this->resolvedQuotationNumber() !== null;
    }

    public function hasInvoice(): bool
    {
        return $this->resolvedInvoiceNumber() !== null;
    }

    public function resolvedQuotationNumber(): ?string
    {
        if (! empty($this->quotation_number)) {
            return $this->quotation_number;
        }

        if ($this->billing_document_type === 'quotation' && ! empty($this->billing_document_number)) {
            return $this->billing_document_number;
        }

        return null;
    }

    public function resolvedInvoiceNumber(): ?string
    {
        if (! empty($this->invoice_number)) {
            return $this->invoice_number;
        }

        if ($this->billing_document_type === 'invoice' && ! empty($this->billing_document_number)) {
            return $this->billing_document_number;
        }

        return null;
    }

    public function resolvedDocumentType(?string $preferred = null): ?string
    {
        $normalized = $preferred !== null ? strtolower(trim($preferred)) : null;

        if ($normalized === 'quotation') {
            return $this->hasQuotation() ? 'quotation' : null;
        }

        if ($normalized === 'invoice') {
            return $this->hasInvoice() ? 'invoice' : null;
        }

        if ($this->hasInvoice()) {
            return 'invoice';
        }

        if ($this->hasQuotation()) {
            return 'quotation';
        }

        return null;
    }

    public function documentNumberFor(string $type): ?string
    {
        return match (strtolower(trim($type))) {
            'quotation' => $this->resolvedQuotationNumber(),
            'invoice' => $this->resolvedInvoiceNumber(),
            default => null,
        };
    }

    public function documentGeneratedAtFor(string $type): ?\Illuminate\Support\Carbon
    {
        return match (strtolower(trim($type))) {
            'quotation' => $this->quotation_generated_at
                ?? ($this->billing_document_type === 'quotation' ? $this->billing_document_generated_at : null)
                ?? $this->submitted_at,
            'invoice' => $this->invoice_generated_at
                ?? ($this->billing_document_type === 'invoice' ? $this->billing_document_generated_at : null)
                ?? $this->submitted_at,
            default => $this->billing_document_generated_at ?? $this->submitted_at,
        };
    }

    public function hasBillingDocument(): bool
    {
        return $this->hasQuotation() || $this->hasInvoice();
    }

    public function billingDocumentLabel(?string $type = null): ?string
    {
        return match ($type ?? $this->resolvedDocumentType()) {
            'quotation' => 'Quotation',
            'invoice' => 'Invoice',
            default => null,
        };
    }

    public function materialsTotal(): float
    {
        $items = $this->relationLoaded('materials') ? $this->materials : $this->materials()->get();

        return round((float) $items->sum(
            fn (ServiceReportMaterial $m): float => (float) $m->quantity * (float) ($m->unit_cost ?? 0)
        ), 2);
    }

    public function expensesTotal(): float
    {
        $items = $this->relationLoaded('expenses') ? $this->expenses : $this->expenses()->get();

        return round((float) $items->sum(
            fn (ServiceReportExpense $e): float => (float) $e->price
        ), 2);
    }

    public function grandTotal(): float
    {
        return round($this->materialsTotal() + $this->expensesTotal(), 2);
    }
}
