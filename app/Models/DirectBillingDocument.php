<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class DirectBillingDocument extends Model
{
    protected $fillable = [
        'technician_id',
        'created_by_user_id',
        'customer_id',
        'worksite_id',
        'customer_mode',
        'customer_name',
        'customer_phone',
        'customer_email',
        'customer_address',
        'title',
        'notes',
        'document_type',
        'quotation_number',
        'quotation_generated_at',
        'invoice_number',
        'invoice_generated_at',
        'materials_subtotal',
        'expenses_subtotal',
        'grand_total',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'quotation_generated_at' => 'datetime',
            'invoice_generated_at' => 'datetime',
            'issued_at' => 'datetime',
            'materials_subtotal' => 'decimal:2',
            'expenses_subtotal' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function worksite(): BelongsTo
    {
        return $this->belongsTo(CustomerWorksite::class, 'worksite_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(DirectBillingMaterial::class, 'direct_billing_document_id')->orderBy('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(DirectBillingExpense::class, 'direct_billing_document_id')->orderBy('id');
    }

    public function customerInvoice(): HasOne
    {
        return $this->hasOne(CustomerInvoice::class, 'direct_billing_document_id');
    }

    public function hasQuotation(): bool
    {
        return ! empty($this->quotation_number);
    }

    public function hasInvoice(): bool
    {
        return ! empty($this->invoice_number);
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

    public function documentNumberFor(?string $type = null): ?string
    {
        $resolved = $this->resolvedDocumentType($type);

        return match ($resolved) {
            'quotation' => $this->quotation_number,
            'invoice' => $this->invoice_number,
            default => null,
        };
    }

    public function documentGeneratedAtFor(?string $type = null): ?Carbon
    {
        $resolved = $this->resolvedDocumentType($type);

        return match ($resolved) {
            'quotation' => $this->quotation_generated_at ?? $this->issued_at,
            'invoice' => $this->invoice_generated_at ?? $this->issued_at,
            default => $this->issued_at,
        };
    }

    public function billingDocumentLabel(?string $type = null): string
    {
        $resolved = $this->resolvedDocumentType($type);

        return $resolved === 'quotation' ? 'Quotation' : 'Invoice';
    }

    public function materialsTotal(): float
    {
        if ($this->relationLoaded('materials')) {
            return round((float) $this->materials->sum(
                fn (DirectBillingMaterial $item) => (float) $item->quantity * (float) $item->unit_cost
            ), 2);
        }

        return round((float) $this->materials_subtotal, 2);
    }

    public function expensesTotal(): float
    {
        if ($this->relationLoaded('expenses')) {
            return round((float) $this->expenses->sum(
                fn (DirectBillingExpense $item) => (float) $item->price
            ), 2);
        }

        return round((float) $this->expenses_subtotal, 2);
    }

    public function grandTotal(): float
    {
        return round($this->materialsTotal() + $this->expensesTotal(), 2);
    }
}
