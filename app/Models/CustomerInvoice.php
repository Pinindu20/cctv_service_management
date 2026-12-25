<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class CustomerInvoice extends Model
{
    protected $fillable = [
        'customer_id',
        'service_report_id',
        'direct_billing_document_id',
        'service_visit_id',
        'complaint_id',
        'invoice_number',
        'invoice_amount',
        'paid_amount',
        'remaining_amount',
        'payment_status',
        'issued_at',
        'last_paid_at',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'invoice_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'issued_at' => 'datetime',
            'last_paid_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function serviceReport(): BelongsTo
    {
        return $this->belongsTo(ServiceReport::class);
    }

    public function directBillingDocument(): BelongsTo
    {
        return $this->belongsTo(DirectBillingDocument::class, 'direct_billing_document_id');
    }

    public function serviceVisit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class);
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerInvoicePayment::class, 'customer_invoice_id')->orderByDesc('paid_at');
    }

    public function ageDays(?Carbon $reference = null): int
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        if ($this->issued_at === null) {
            return 0;
        }

        $issuedDay = $this->issued_at->copy()->timezone($tz)->startOfDay();
        $refDay = ($reference ? $reference->copy() : now($tz))->timezone($tz)->startOfDay();

        return max(0, (int) $issuedDay->diffInDays($refDay, false));
    }

    public function ageLabel(?Carbon $reference = null): string
    {
        $days = $this->ageDays($reference);

        return match ($days) {
            0 => '0 days (Today)',
            1 => '1 day',
            default => "{$days} days",
        };
    }

    public function ageBadgeVariant(?Carbon $reference = null): string
    {
        $days = $this->ageDays($reference);

        return match (true) {
            $days > 60 => 'danger',
            $days > 30 => 'amber',
            default => 'neutral',
        };
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            'paid' => 'Paid',
            'partial' => 'Partial',
            default => 'Unpaid',
        };
    }

    public function paymentStatusBadgeVariant(): string
    {
        return match ($this->payment_status) {
            'paid' => 'success',
            'partial' => 'amber',
            default => 'danger',
        };
    }
}
