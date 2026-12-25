<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\DirectBillingDocument;
use App\Models\ServiceReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CustomerInvoiceService
{
    public function syncFromServiceReport(ServiceReport $report, ?User $actor = null): ?CustomerInvoice
    {
        if (! $report->hasInvoice()) {
            return null;
        }

        $report->load([
            'serviceVisit.complaint',
            'serviceVisit.worksite',
            'materials',
            'expenses',
        ]);

        $visit = $report->serviceVisit;
        $customerId = $visit?->complaint?->customer_id ?? $visit?->worksite?->customer_id;
        if (! $customerId) {
            return null;
        }

        $invoiceNumber = $report->resolvedInvoiceNumber();
        if (! $invoiceNumber) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($report, $visit, $customerId, $invoiceNumber, $actor, $tz): CustomerInvoice {
            /** @var CustomerInvoice|null $existing */
            $existing = CustomerInvoice::query()
                ->where('service_report_id', $report->id)
                ->lockForUpdate()
                ->first();

            $invoiceAmount = round($report->grandTotal(), 2);

            if ($existing !== null) {
                $paidAmount = round((float) $existing->paid_amount, 2);
                $remaining = max(0.0, round($invoiceAmount - $paidAmount, 2));
                $status = $this->resolvePaymentStatus($invoiceAmount, $paidAmount, $remaining);

                $existing->update([
                    'customer_id' => $customerId,
                    'service_visit_id' => $visit?->id,
                    'complaint_id' => $visit?->complaint_id,
                    'invoice_number' => $invoiceNumber,
                    'invoice_amount' => $invoiceAmount,
                    'remaining_amount' => $remaining,
                    'payment_status' => $status,
                ]);

                return $existing->fresh();
            }

            $issuedAt = $report->documentGeneratedAtFor('invoice') ?? now($tz);
            $status = $invoiceAmount <= 0.0 ? 'paid' : 'unpaid';

            return CustomerInvoice::query()->create([
                'customer_id' => $customerId,
                'service_report_id' => $report->id,
                'service_visit_id' => $visit?->id,
                'complaint_id' => $visit?->complaint_id,
                'invoice_number' => $invoiceNumber,
                'invoice_amount' => $invoiceAmount,
                'paid_amount' => 0.00,
                'remaining_amount' => $invoiceAmount,
                'payment_status' => $status,
                'issued_at' => $issuedAt,
                'created_by_user_id' => $actor?->id,
            ]);
        });
    }

    public function syncFromDirectBillingDocument(DirectBillingDocument $document, ?User $actor = null): ?CustomerInvoice
    {
        if (! $document->hasInvoice() || $document->customer_id === null || ! $document->invoice_number) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($document, $actor, $tz): CustomerInvoice {
            /** @var CustomerInvoice|null $existing */
            $existing = CustomerInvoice::query()
                ->where('direct_billing_document_id', $document->id)
                ->lockForUpdate()
                ->first();

            $invoiceAmount = round((float) $document->grand_total, 2);

            if ($existing !== null) {
                $paidAmount = round((float) $existing->paid_amount, 2);
                $remaining = max(0.0, round($invoiceAmount - $paidAmount, 2));
                $status = $this->resolvePaymentStatus($invoiceAmount, $paidAmount, $remaining);

                $existing->update([
                    'customer_id' => $document->customer_id,
                    'service_report_id' => null,
                    'service_visit_id' => null,
                    'complaint_id' => null,
                    'invoice_number' => $document->invoice_number,
                    'invoice_amount' => $invoiceAmount,
                    'remaining_amount' => $remaining,
                    'payment_status' => $status,
                ]);

                return $existing->fresh();
            }

            $issuedAt = $document->invoice_generated_at ?? $document->issued_at ?? now($tz);
            $status = $invoiceAmount <= 0.0 ? 'paid' : 'unpaid';

            return CustomerInvoice::query()->create([
                'customer_id' => $document->customer_id,
                'service_report_id' => null,
                'direct_billing_document_id' => $document->id,
                'service_visit_id' => null,
                'complaint_id' => null,
                'invoice_number' => $document->invoice_number,
                'invoice_amount' => $invoiceAmount,
                'paid_amount' => 0.00,
                'remaining_amount' => $invoiceAmount,
                'payment_status' => $status,
                'issued_at' => $issuedAt,
                'created_by_user_id' => $actor?->id,
            ]);
        });
    }

    public function recordPayment(
        CustomerInvoice $invoice,
        float $amount,
        User $actor,
        ?string $notes = null
    ): CustomerInvoice {
        $roundedAmount = round($amount, 2);
        if ($roundedAmount <= 0.0) {
            throw new DomainException(
                'Payment amount must be greater than zero.',
                'INVALID_PAYMENT_AMOUNT',
                422
            );
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($invoice, $roundedAmount, $actor, $notes, $tz): CustomerInvoice {
            /** @var CustomerInvoice $locked */
            $locked = CustomerInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            $invoiceAmount = round((float) $locked->invoice_amount, 2);
            $currentPaid = round((float) $locked->paid_amount, 2);
            $currentRemaining = round((float) $locked->remaining_amount, 2);

            if ($currentRemaining <= 0.0) {
                throw new DomainException(
                    'This invoice is already fully paid.',
                    'INVOICE_ALREADY_PAID',
                    422
                );
            }

            if ($roundedAmount > $invoiceAmount) {
                throw new DomainException(
                    'Payment amount cannot be greater than the invoice amount.',
                    'PAYMENT_EXCEEDS_INVOICE',
                    422
                );
            }

            if ($roundedAmount > $currentRemaining) {
                throw new DomainException(
                    'Payment amount cannot be greater than the remaining amount.',
                    'PAYMENT_EXCEEDS_REMAINING',
                    422
                );
            }

            $now = now($tz);
            CustomerInvoicePayment::query()->create([
                'customer_invoice_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'amount' => $roundedAmount,
                'paid_at' => $now,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'recorded_by_user_id' => $actor->id,
            ]);

            $newPaid = round($currentPaid + $roundedAmount, 2);
            $newRemaining = max(0.0, round($invoiceAmount - $newPaid, 2));
            $status = $this->resolvePaymentStatus($invoiceAmount, $newPaid, $newRemaining);

            $locked->update([
                'paid_amount' => $newPaid,
                'remaining_amount' => $newRemaining,
                'payment_status' => $status,
                'last_paid_at' => $now,
            ]);

            return $locked->fresh(['payments.recordedBy']);
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CustomerInvoice>
     */
    public function filterCustomerInvoicesQuery(Customer $customer, array $filters): Builder
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $today = now($tz)->startOfDay();

        $query = CustomerInvoice::query()->where('customer_id', $customer->id);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where('invoice_number', 'like', "%{$search}%");
        }

        $paymentStatus = trim((string) ($filters['payment_status'] ?? ''));
        if (in_array($paymentStatus, ['unpaid', 'partial', 'paid'], true)) {
            $query->where('payment_status', $paymentStatus);
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $query->where('issued_at', '>=', Carbon::parse($dateFrom, $tz)->startOfDay());
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            $query->where('issued_at', '<=', Carbon::parse($dateTo, $tz)->endOfDay());
        }

        $ageRange = trim((string) ($filters['age_range'] ?? ''));
        [$minDays, $maxDays] = match ($ageRange) {
            '0_7' => [0, 7],
            '8_30' => [8, 30],
            '31_60' => [31, 60],
            '61_90' => [61, 90],
            '90_plus' => [91, null],
            default => [
                isset($filters['age_min']) && $filters['age_min'] !== '' ? max(0, (int) $filters['age_min']) : null,
                isset($filters['age_max']) && $filters['age_max'] !== '' ? max(0, (int) $filters['age_max']) : null,
            ],
        };

        if ($minDays !== null) {
            $query->where('issued_at', '<=', $today->copy()->subDays($minDays)->endOfDay());
        }

        if ($maxDays !== null) {
            $query->where('issued_at', '>=', $today->copy()->subDays($maxDays)->startOfDay());
        }

        return $query->orderByDesc('issued_at')->orderByDesc('id');
    }

    /**
     * @param  Builder<CustomerInvoice>  $query
     * @return array{invoice_count: int, total_invoice_amount: float, total_paid_amount: float, total_remaining_amount: float}
     */
    public function summarizeInvoices(Builder $query): array
    {
        $row = (clone $query)
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw('COALESCE(SUM(invoice_amount), 0) as total_invoice_amount')
            ->selectRaw('COALESCE(SUM(paid_amount), 0) as total_paid_amount')
            ->selectRaw('COALESCE(SUM(remaining_amount), 0) as total_remaining_amount')
            ->first();

        return [
            'invoice_count' => (int) ($row?->invoice_count ?? 0),
            'total_invoice_amount' => round((float) ($row?->total_invoice_amount ?? 0), 2),
            'total_paid_amount' => round((float) ($row?->total_paid_amount ?? 0), 2),
            'total_remaining_amount' => round((float) ($row?->total_remaining_amount ?? 0), 2),
        ];
    }

    private function resolvePaymentStatus(float $invoiceAmount, float $paidAmount, float $remaining): string
    {
        if ($remaining <= 0.0) {
            return 'paid';
        }

        if ($paidAmount > 0.0) {
            return 'partial';
        }

        return $invoiceAmount <= 0.0 ? 'paid' : 'unpaid';
    }
}
