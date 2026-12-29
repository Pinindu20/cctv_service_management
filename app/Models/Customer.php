<?php

namespace App\Models;

use App\Enums\CustomerType;
use App\Exceptions\DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'customer_code',
        'customer_type',
        'company_name',
        'billing_address',
        'notes',
        'existing_outstanding_amount',
        'existing_outstanding_paid',
        'existing_outstanding_remaining',
        'existing_outstanding_last_paid_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (Customer $customer): void {
            if ($customer->isDirty('customer_code')) {
                throw new DomainException(
                    'Customer code cannot be changed after generation.',
                    'CUSTOMER_CODE_IMMUTABLE',
                    422
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'customer_type' => CustomerType::class,
            'existing_outstanding_amount' => 'decimal:2',
            'existing_outstanding_paid' => 'decimal:2',
            'existing_outstanding_remaining' => 'decimal:2',
            'existing_outstanding_last_paid_at' => 'datetime',
        ];
    }

    public function existingOutstandingStatus(): string
    {
        $amount = round((float) ($this->existing_outstanding_amount ?? 0), 2);
        $paid = round((float) ($this->existing_outstanding_paid ?? 0), 2);
        $remaining = round((float) ($this->existing_outstanding_remaining ?? 0), 2);

        if ($amount <= 0.0 || $remaining <= 0.0) {
            return 'paid';
        }

        if ($paid > 0.0) {
            return 'partial';
        }

        return 'unpaid';
    }

    public function existingOutstandingStatusLabel(): string
    {
        return match ($this->existingOutstandingStatus()) {
            'paid' => 'Paid',
            'partial' => 'Partial',
            default => 'Unpaid',
        };
    }

    public function existingOutstandingStatusBadgeVariant(): string
    {
        return match ($this->existingOutstandingStatus()) {
            'paid' => 'success',
            'partial' => 'amber',
            default => 'danger',
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function worksites(): HasMany
    {
        return $this->hasMany(CustomerWorksite::class);
    }

    public function contacts(): HasManyThrough
    {
        return $this->hasManyThrough(
            CustomerContact::class,
            CustomerWorksite::class,
            'customer_id',
            'worksite_id'
        );
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function serviceVisits(): HasManyThrough
    {
        return $this->hasManyThrough(
            ServiceVisit::class,
            CustomerWorksite::class,
            'customer_id',
            'worksite_id'
        );
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(ComplaintFeedback::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CustomerInvoice::class);
    }

    public function invoicePayments(): HasMany
    {
        return $this->hasMany(CustomerInvoicePayment::class);
    }
}
