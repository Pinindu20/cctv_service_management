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
use Illuminate\Support\Str;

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

    public function getOverallRemainingAmount(Customer $customer): float
    {
        $existingRemaining = (float) ($customer->existing_outstanding_remaining ?? 0);
        $invoicesRemaining = (float) CustomerInvoice::query()
            ->where('customer_id', $customer->id)
            ->sum('remaining_amount');

        return round($existingRemaining + $invoicesRemaining, 2);
    }

    /**
     * @return array{
     *     amount: float,
     *     paid_amount: float,
     *     remaining_amount: float,
     *     payment_status: string,
     *     payment_status_label: string,
     *     payment_status_badge_variant: string,
     *     last_paid_at: Carbon|null
     * }
     */
    public function formatExistingOutstanding(Customer $customer): array
    {
        return [
            'amount' => round((float) ($customer->existing_outstanding_amount ?? 0), 2),
            'paid_amount' => round((float) ($customer->existing_outstanding_paid ?? 0), 2),
            'remaining_amount' => round((float) ($customer->existing_outstanding_remaining ?? 0), 2),
            'payment_status' => $customer->existingOutstandingStatus(),
            'payment_status_label' => $customer->existingOutstandingStatusLabel(),
            'payment_status_badge_variant' => $customer->existingOutstandingStatusBadgeVariant(),
            'last_paid_at' => $customer->existing_outstanding_last_paid_at,
        ];
    }

    public function recordExistingOutstandingPayment(
        Customer $customer,
        float $amount,
        User $actor,
        ?string $notes = null
    ): Customer {
        $roundedAmount = round($amount, 2);
        if ($roundedAmount <= 0.0) {
            throw new DomainException(
                'Payment amount must be greater than zero.',
                'INVALID_PAYMENT_AMOUNT',
                422
            );
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($customer, $roundedAmount, $actor, $notes, $tz): Customer {
            /** @var Customer $locked */
            $locked = Customer::query()
                ->whereKey($customer->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingAmount = round((float) ($locked->existing_outstanding_amount ?? 0), 2);
            $currentPaid = round((float) ($locked->existing_outstanding_paid ?? 0), 2);
            $currentRemaining = round((float) ($locked->existing_outstanding_remaining ?? 0), 2);

            if ($existingAmount <= 0.0 || $currentRemaining <= 0.0) {
                throw new DomainException(
                    'Existing outstanding is already fully paid.',
                    'EXISTING_OUTSTANDING_ALREADY_PAID',
                    422
                );
            }

            if ($roundedAmount > $existingAmount) {
                throw new DomainException(
                    'Payment amount cannot be greater than the existing outstanding amount.',
                    'PAYMENT_EXCEEDS_EXISTING_OUTSTANDING',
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
                'customer_invoice_id' => null,
                'customer_id' => $locked->id,
                'amount' => $roundedAmount,
                'paid_at' => $now,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'recorded_by_user_id' => $actor->id,
            ]);

            $newPaid = round($currentPaid + $roundedAmount, 2);
            $newRemaining = max(0.0, round($existingAmount - $newPaid, 2));

            $locked->update([
                'existing_outstanding_paid' => $newPaid,
                'existing_outstanding_remaining' => $newRemaining,
                'existing_outstanding_last_paid_at' => $now,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @return array{amount: float, paid_at: Carbon|null, invoice_numbers: list<string>, notes: string|null, is_batch: bool}|null
     */
    public function getLatestPaymentSummary(Customer $customer): ?array
    {
        /** @var CustomerInvoicePayment|null $latest */
        $latest = CustomerInvoicePayment::query()
            ->with('invoice:id,invoice_number')
            ->where('customer_id', $customer->id)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->first();

        if ($latest === null) {
            return null;
        }

        if ($latest->settlement_batch_id !== null) {
            $batchPayments = CustomerInvoicePayment::query()
                ->with('invoice:id,invoice_number')
                ->where('customer_id', $customer->id)
                ->where('settlement_batch_id', $latest->settlement_batch_id)
                ->orderBy('id')
                ->get();

            $amount = round((float) $batchPayments->sum('amount'), 2);
            $invoiceNumbers = $batchPayments
                ->map(fn (CustomerInvoicePayment $payment): ?string => $payment->invoice?->invoice_number
                    ?? ($payment->customer_invoice_id === null ? 'Existing Outstanding' : null))
                ->filter()
                ->unique()
                ->values()
                ->all();

            return [
                'amount' => $amount,
                'paid_at' => $latest->paid_at,
                'invoice_numbers' => $invoiceNumbers,
                'notes' => $latest->notes,
                'is_batch' => count($invoiceNumbers) > 1,
            ];
        }

        $label = $latest->invoice?->invoice_number
            ?? ($latest->customer_invoice_id === null ? 'Existing Outstanding' : null);
        $invoiceNumbers = $label !== null ? [$label] : [];

        return [
            'amount' => round((float) $latest->amount, 2),
            'paid_at' => $latest->paid_at,
            'invoice_numbers' => $invoiceNumbers,
            'notes' => $latest->notes,
            'is_batch' => false,
        ];
    }

    /**
     * @return array{
     *     previous_outstanding_invoices: \Illuminate\Support\Collection<int, CustomerInvoice>,
     *     existing_outstanding_amount: float,
     *     existing_outstanding_paid: float,
     *     existing_outstanding_remaining: float,
     *     previous_outstanding_total: float,
     *     current_invoice_amount: float,
     *     current_invoice_paid: float,
     *     current_invoice_remaining: float,
     *     total_amount_due: float,
     *     last_payment: array{amount: float, paid_at: Carbon|null, invoice_numbers: list<string>, notes: string|null, is_batch: bool}|null
     * }
     */
    public function getInvoicePaymentHistorySummary(
        Customer $customer,
        ?CustomerInvoice $currentInvoice,
        float $currentInvoiceTotal
    ): array {
        $previousOutstandingQuery = CustomerInvoice::query()
            ->where('customer_id', $customer->id)
            ->where('remaining_amount', '>', 0);

        if ($currentInvoice !== null) {
            $previousOutstandingQuery->where('id', '!=', $currentInvoice->id);
        }

        $previousOutstandingInvoices = $previousOutstandingQuery
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get([
                'id',
                'invoice_number',
                'issued_at',
                'invoice_amount',
                'paid_amount',
                'remaining_amount',
                'payment_status',
            ]);

        $existingAmount = round((float) ($customer->existing_outstanding_amount ?? 0), 2);
        $existingPaid = round((float) ($customer->existing_outstanding_paid ?? 0), 2);
        $existingRemaining = round((float) ($customer->existing_outstanding_remaining ?? 0), 2);

        $previousInvoicesTotal = round((float) $previousOutstandingInvoices->sum('remaining_amount'), 2);
        $previousOutstandingTotal = round($previousInvoicesTotal + $existingRemaining, 2);
        $currentInvoiceAmount = round($currentInvoiceTotal, 2);
        $currentInvoicePaid = $currentInvoice !== null
            ? round((float) $currentInvoice->paid_amount, 2)
            : 0.0;
        $currentInvoiceRemaining = $currentInvoice !== null
            ? round((float) $currentInvoice->remaining_amount, 2)
            : $currentInvoiceAmount;

        return [
            'previous_outstanding_invoices' => $previousOutstandingInvoices,
            'existing_outstanding_amount' => $existingAmount,
            'existing_outstanding_paid' => $existingPaid,
            'existing_outstanding_remaining' => $existingRemaining,
            'previous_outstanding_total' => $previousOutstandingTotal,
            'current_invoice_amount' => $currentInvoiceAmount,
            'current_invoice_paid' => $currentInvoicePaid,
            'current_invoice_remaining' => $currentInvoiceRemaining,
            'total_amount_due' => round($currentInvoiceRemaining + $previousOutstandingTotal, 2),
            'last_payment' => $this->getLatestPaymentSummary($customer),
        ];
    }

    /**
     * Automatically settles customer existing outstanding first, then open invoices starting from the oldest (FIFO).
     *
     * @return array{
     *     settlement_batch_id: string,
     *     paid_at: Carbon,
     *     total_allocated: float,
     *     settled_count: int,
     *     remaining_outstanding: float,
     *     allocations: list<array{
     *         invoice_id: int|null,
     *         is_existing_outstanding: bool,
     *         invoice_number: string,
     *         applied_amount: float,
     *         paid_amount: float,
     *         remaining_amount: float,
     *         payment_status: string,
     *         payment_status_label: string
     *     }>
     * }
     */
    public function settleOutstanding(
        Customer $customer,
        float $amount,
        User $actor,
        ?string $notes = null
    ): array {
        $roundedAmount = round($amount, 2);
        if ($roundedAmount <= 0.0) {
            throw new DomainException(
                'Settlement amount must be greater than zero.',
                'INVALID_PAYMENT_AMOUNT',
                422
            );
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($customer, $roundedAmount, $actor, $notes, $tz): array {
            /** @var Customer $lockedCustomer */
            $lockedCustomer = Customer::query()
                ->whereKey($customer->id)
                ->lockForUpdate()
                ->firstOrFail();

            $openInvoices = CustomerInvoice::query()
                ->where('customer_id', $lockedCustomer->id)
                ->where('remaining_amount', '>', 0)
                ->orderBy('issued_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $existingAmount = round((float) ($lockedCustomer->existing_outstanding_amount ?? 0), 2);
            $existingPaid = round((float) ($lockedCustomer->existing_outstanding_paid ?? 0), 2);
            $existingRemaining = round((float) ($lockedCustomer->existing_outstanding_remaining ?? 0), 2);
            $invoicesOutstanding = round((float) $openInvoices->sum('remaining_amount'), 2);
            $totalOutstanding = round($existingRemaining + $invoicesOutstanding, 2);

            if ($totalOutstanding <= 0.0) {
                throw new DomainException(
                    'This customer has no outstanding balance to settle.',
                    'NO_OUTSTANDING_INVOICES',
                    422
                );
            }

            if ($roundedAmount > $totalOutstanding) {
                throw new DomainException(
                    'Settlement amount cannot be greater than the total remaining amount ('.number_format($totalOutstanding, 2).').',
                    'PAYMENT_EXCEEDS_OUTSTANDING',
                    422
                );
            }

            $batchId = (string) Str::uuid();
            $now = now($tz);
            $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
            $unallocated = $roundedAmount;
            $allocations = [];

            // Priority 1: settle Existing Outstanding (opening balance) first
            if ($existingRemaining > 0.0 && $unallocated > 0.0001) {
                $applied = round(min($unallocated, $existingRemaining), 2);
                if ($applied > 0.0) {
                    CustomerInvoicePayment::query()->create([
                        'customer_invoice_id' => null,
                        'customer_id' => $lockedCustomer->id,
                        'settlement_batch_id' => $batchId,
                        'amount' => $applied,
                        'paid_at' => $now,
                        'notes' => $cleanNotes,
                        'recorded_by_user_id' => $actor->id,
                    ]);

                    $newExistingPaid = round($existingPaid + $applied, 2);
                    $newExistingRemaining = max(0.0, round($existingAmount - $newExistingPaid, 2));
                    $existingStatus = $this->resolvePaymentStatus($existingAmount, $newExistingPaid, $newExistingRemaining);

                    $lockedCustomer->update([
                        'existing_outstanding_paid' => $newExistingPaid,
                        'existing_outstanding_remaining' => $newExistingRemaining,
                        'existing_outstanding_last_paid_at' => $now,
                    ]);

                    $unallocated = round($unallocated - $applied, 2);

                    $allocations[] = [
                        'invoice_id' => null,
                        'is_existing_outstanding' => true,
                        'invoice_number' => 'Existing Outstanding',
                        'applied_amount' => $applied,
                        'paid_amount' => $newExistingPaid,
                        'remaining_amount' => $newExistingRemaining,
                        'payment_status' => $existingStatus,
                        'payment_status_label' => match ($existingStatus) {
                            'paid' => 'Paid',
                            'partial' => 'Partial',
                            default => 'Unpaid',
                        },
                    ];
                }
            }

            // Priority 2: settle open invoices oldest-to-newest (FIFO)
            foreach ($openInvoices as $invoice) {
                if ($unallocated <= 0.0001) {
                    break;
                }

                $invoiceAmount = round((float) $invoice->invoice_amount, 2);
                $currentPaid = round((float) $invoice->paid_amount, 2);
                $currentRemaining = round((float) $invoice->remaining_amount, 2);
                if ($currentRemaining <= 0.0) {
                    continue;
                }

                $applied = round(min($unallocated, $currentRemaining), 2);
                if ($applied <= 0.0) {
                    continue;
                }

                CustomerInvoicePayment::query()->create([
                    'customer_invoice_id' => $invoice->id,
                    'customer_id' => $invoice->customer_id,
                    'settlement_batch_id' => $batchId,
                    'amount' => $applied,
                    'paid_at' => $now,
                    'notes' => $cleanNotes,
                    'recorded_by_user_id' => $actor->id,
                ]);

                $newPaid = round($currentPaid + $applied, 2);
                $newRemaining = max(0.0, round($invoiceAmount - $newPaid, 2));
                $status = $this->resolvePaymentStatus($invoiceAmount, $newPaid, $newRemaining);

                $invoice->update([
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newRemaining,
                    'payment_status' => $status,
                    'last_paid_at' => $now,
                ]);

                $unallocated = round($unallocated - $applied, 2);

                $allocations[] = [
                    'invoice_id' => (int) $invoice->id,
                    'is_existing_outstanding' => false,
                    'invoice_number' => (string) $invoice->invoice_number,
                    'applied_amount' => $applied,
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newRemaining,
                    'payment_status' => $status,
                    'payment_status_label' => match ($status) {
                        'paid' => 'Paid',
                        'partial' => 'Partial',
                        default => 'Unpaid',
                    },
                ];
            }

            return [
                'settlement_batch_id' => $batchId,
                'paid_at' => $now,
                'total_allocated' => $roundedAmount,
                'settled_count' => count($allocations),
                'remaining_outstanding' => max(0.0, round($totalOutstanding - $roundedAmount, 2)),
                'allocations' => $allocations,
            ];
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
     * @param  array<string, mixed>  $filters
     * @return array{invoice_count: int, total_invoice_amount: float, total_paid_amount: float, total_remaining_amount: float}
     */
    public function summarizeInvoices(Builder $query, ?Customer $customer = null, array $filters = []): array
    {
        $row = (clone $query)
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw('COALESCE(SUM(invoice_amount), 0) as total_invoice_amount')
            ->selectRaw('COALESCE(SUM(paid_amount), 0) as total_paid_amount')
            ->selectRaw('COALESCE(SUM(remaining_amount), 0) as total_remaining_amount')
            ->first();

        $totalAmount = round((float) ($row?->total_invoice_amount ?? 0), 2);
        $totalPaid = round((float) ($row?->total_paid_amount ?? 0), 2);
        $totalRemaining = round((float) ($row?->total_remaining_amount ?? 0), 2);

        if ($customer !== null && (float) ($customer->existing_outstanding_amount ?? 0) > 0.0) {
            $hasInvoiceOnlyFilter = trim((string) ($filters['search'] ?? '')) !== ''
                || trim((string) ($filters['age_range'] ?? '')) !== ''
                || trim((string) ($filters['date_from'] ?? '')) !== ''
                || trim((string) ($filters['date_to'] ?? '')) !== '';
            $statusFilter = trim((string) ($filters['payment_status'] ?? ''));
            $statusMatches = $statusFilter === '' || $statusFilter === $customer->existingOutstandingStatus();

            if (! $hasInvoiceOnlyFilter && $statusMatches) {
                $totalAmount = round($totalAmount + (float) $customer->existing_outstanding_amount, 2);
                $totalPaid = round($totalPaid + (float) $customer->existing_outstanding_paid, 2);
                $totalRemaining = round($totalRemaining + (float) $customer->existing_outstanding_remaining, 2);
            }
        }

        return [
            'invoice_count' => (int) ($row?->invoice_count ?? 0),
            'total_invoice_amount' => $totalAmount,
            'total_paid_amount' => $totalPaid,
            'total_remaining_amount' => $totalRemaining,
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
