<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\DirectBillingDocument;
use App\Models\ServiceReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CustomerBillingService
{
    public function __construct(
        private readonly CustomerInvoiceService $invoiceService,
        private readonly CompanyDetailService $companyDetailService,
    ) {}

    /**
     * @return array{
     *     currency: string,
     *     invoice_count: int,
     *     quotation_count: int,
     *     payment_count: int,
     *     total_invoice_amount: float,
     *     total_paid_amount: float,
     *     total_remaining_amount: float,
     *     invoices_only_amount: float,
     *     existing_outstanding: array{
     *         amount: float,
     *         paid_amount: float,
     *         remaining_amount: float,
     *         payment_status: string,
     *         payment_status_label: string,
     *         payment_status_badge_variant: string,
     *         last_paid_at: Carbon|null
     *     },
     *     last_payment: array{amount: float, paid_at: Carbon|null, invoice_numbers: list<string>, notes: string|null, is_batch: bool}|null
     * }
     */
    public function getHeaderSummary(Customer $customer): array
    {
        $invoiceQuery = $this->invoiceService->filterCustomerInvoicesQuery($customer, []);
        $summary = $this->invoiceService->summarizeInvoices(clone $invoiceQuery, $customer, []);
        $invoicesOnlyAmount = round((float) CustomerInvoice::query()
            ->where('customer_id', $customer->id)
            ->sum('invoice_amount'), 2);
        $existingOutstanding = $this->invoiceService->formatExistingOutstanding($customer);
        $lastPayment = $this->invoiceService->getLatestPaymentSummary($customer);
        $quotationCount = $this->getQuotations($customer, [])->count();
        $paymentCount = CustomerInvoicePayment::query()
            ->where('customer_id', $customer->id)
            ->count();
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        return [
            'currency' => $currency,
            'invoice_count' => (int) ($summary['invoice_count'] ?? 0),
            'quotation_count' => $quotationCount,
            'payment_count' => $paymentCount,
            'total_invoice_amount' => round((float) ($summary['total_invoice_amount'] ?? 0), 2),
            'total_paid_amount' => round((float) ($summary['total_paid_amount'] ?? 0), 2),
            'total_remaining_amount' => round((float) ($summary['total_remaining_amount'] ?? 0), 2),
            'invoices_only_amount' => $invoicesOnlyAmount,
            'existing_outstanding' => $existingOutstanding,
            'last_payment' => $lastPayment,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CustomerInvoice>
     */
    public function invoicesQuery(Customer $customer, array $filters = []): Builder
    {
        return $this->invoiceService
            ->filterCustomerInvoicesQuery($customer, $filters)
            ->with([
                'serviceReport.serviceVisit.worksite:id,site_name',
                'directBillingDocument.worksite:id,site_name',
                'complaint.worksite:id,site_name',
                'payments',
            ])
            ->withCount('payments');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array{
     *     key: string,
     *     source: string,
     *     source_label: string,
     *     id: int,
     *     quotation_number: string,
     *     issued_at: Carbon|null,
     *     materials_subtotal: float,
     *     expenses_subtotal: float,
     *     total_amount: float,
     *     title: string,
     *     reference_number: string|null,
     *     report_number: string|null,
     *     complaint_id: int|null,
     *     complaint_number: string|null,
     *     worksite_name: string|null,
     *     has_invoice: bool,
     *     invoice_number: string|null,
     *     status: string,
     *     status_label: string
     * }>
     */
    public function getQuotations(Customer $customer, array $filters = []): Collection
    {
        $serviceReportQuotations = ServiceReport::query()
            ->with([
                'serviceVisit.complaint.worksite:id,site_name',
                'serviceVisit.worksite:id,site_name',
                'materials',
                'expenses',
            ])
            ->where(function (Builder $query) use ($customer): void {
                $query->whereHas('serviceVisit.complaint', fn (Builder $sub) => $sub->where('customer_id', $customer->id))
                    ->orWhereHas('serviceVisit.worksite', fn (Builder $sub) => $sub->where('customer_id', $customer->id));
            })
            ->where(function (Builder $query): void {
                $query->where(function (Builder $sub): void {
                    $sub->whereNotNull('quotation_number')->where('quotation_number', '!=', '');
                })->orWhere(function (Builder $sub): void {
                    $sub->where('billing_document_type', 'quotation')
                        ->whereNotNull('billing_document_number')
                        ->where('billing_document_number', '!=', '');
                });
            })
            ->get()
            ->map(function (ServiceReport $report): array {
                $visit = $report->serviceVisit;
                $complaint = $visit?->complaint;
                $worksite = $complaint?->worksite ?? $visit?->worksite;
                $hasInvoice = $report->hasInvoice();
                $materialsSubtotal = $report->materialsTotal();
                $expensesSubtotal = $report->expensesTotal();
                $totalAmount = round($materialsSubtotal + $expensesSubtotal, 2);

                return [
                    'key' => "sr-{$report->id}",
                    'source' => 'service_report',
                    'source_label' => 'Service Report',
                    'id' => (int) $report->id,
                    'quotation_number' => (string) $report->resolvedQuotationNumber(),
                    'issued_at' => $report->documentGeneratedAtFor('quotation'),
                    'materials_subtotal' => $materialsSubtotal,
                    'expenses_subtotal' => $expensesSubtotal,
                    'total_amount' => $totalAmount,
                    'title' => (string) ($complaint?->title ?: "Service Report {$report->report_number}"),
                    'reference_number' => $report->report_number ?: $complaint?->complaint_number,
                    'report_number' => $report->report_number,
                    'complaint_id' => $complaint ? (int) $complaint->id : null,
                    'complaint_number' => $complaint?->complaint_number,
                    'worksite_name' => $worksite?->site_name,
                    'has_invoice' => $hasInvoice,
                    'invoice_number' => $report->resolvedInvoiceNumber(),
                    'status' => $hasInvoice ? 'invoiced' : 'quoted',
                    'status_label' => $hasInvoice ? 'Invoiced' : 'Quotation Issued',
                ];
            });

        $directQuotations = DirectBillingDocument::query()
            ->with([
                'worksite:id,site_name',
                'materials',
                'expenses',
            ])
            ->where('customer_id', $customer->id)
            ->whereNotNull('quotation_number')
            ->where('quotation_number', '!=', '')
            ->get()
            ->map(function (DirectBillingDocument $document): array {
                $hasInvoice = $document->hasInvoice();
                $materialsSubtotal = $document->materialsTotal();
                $expensesSubtotal = $document->expensesTotal();
                $totalAmount = round($materialsSubtotal + $expensesSubtotal, 2);

                return [
                    'key' => "dbd-{$document->id}",
                    'source' => 'direct_billing',
                    'source_label' => 'Direct Billing',
                    'id' => (int) $document->id,
                    'quotation_number' => (string) $document->quotation_number,
                    'issued_at' => $document->documentGeneratedAtFor('quotation'),
                    'materials_subtotal' => $materialsSubtotal,
                    'expenses_subtotal' => $expensesSubtotal,
                    'total_amount' => $totalAmount,
                    'title' => (string) ($document->title ?: 'Direct Sale / Quotation'),
                    'reference_number' => $document->quotation_number,
                    'report_number' => null,
                    'complaint_id' => null,
                    'complaint_number' => null,
                    'worksite_name' => $document->worksite?->site_name,
                    'has_invoice' => $hasInvoice,
                    'invoice_number' => $document->invoice_number,
                    'status' => $hasInvoice ? 'invoiced' : 'quoted',
                    'status_label' => $hasInvoice ? 'Invoiced' : 'Quotation Issued',
                ];
            });

        $items = $serviceReportQuotations->concat($directQuotations);

        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        if ($search !== '') {
            $items = $items->filter(function (array $item) use ($search): bool {
                $haystack = strtolower(implode(' ', array_filter([
                    $item['quotation_number'] ?? '',
                    $item['title'] ?? '',
                    $item['reference_number'] ?? '',
                    $item['worksite_name'] ?? '',
                    $item['invoice_number'] ?? '',
                ])));

                return str_contains($haystack, $search);
            });
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if (in_array($status, ['quoted', 'invoiced'], true)) {
            $items = $items->where('status', $status);
        }

        $source = trim((string) ($filters['source'] ?? ''));
        if (in_array($source, ['service_report', 'direct_billing'], true)) {
            $items = $items->where('source', $source);
        }

        return $items
            ->sort(function (array $a, array $b): int {
                $tsA = $a['issued_at'] instanceof Carbon ? $a['issued_at']->getTimestamp() : 0;
                $tsB = $b['issued_at'] instanceof Carbon ? $b['issued_at']->getTimestamp() : 0;

                if ($tsA !== $tsB) {
                    return $tsB <=> $tsA;
                }

                return $b['id'] <=> $a['id'];
            })
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CustomerInvoicePayment>
     */
    public function paymentsQuery(Customer $customer, array $filters = []): Builder
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        $query = CustomerInvoicePayment::query()
            ->with([
                'invoice:id,invoice_number,invoice_amount,paid_amount,remaining_amount,payment_status',
                'recordedBy:id,name',
            ])
            ->where('customer_id', $customer->id);

        $paymentType = trim((string) ($filters['payment_type'] ?? ''));
        if ($paymentType === 'invoice') {
            $query->whereNotNull('customer_invoice_id');
        } elseif ($paymentType === 'existing_outstanding') {
            $query->whereNull('customer_invoice_id');
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $matchesExisting = str_contains(strtolower($search), 'existing');
            $query->where(function (Builder $sub) use ($search, $matchesExisting): void {
                $sub->where('notes', 'like', "%{$search}%")
                    ->orWhere('settlement_batch_id', 'like', "%{$search}%")
                    ->orWhereHas('invoice', fn (Builder $inv) => $inv->where('invoice_number', 'like', "%{$search}%"));

                if ($matchesExisting) {
                    $sub->orWhereNull('customer_invoice_id');
                }
            });
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $query->where('paid_at', '>=', Carbon::parse($dateFrom, $tz)->startOfDay());
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            $query->where('paid_at', '<=', Carbon::parse($dateTo, $tz)->endOfDay());
        }

        return $query->orderByDesc('paid_at')->orderByDesc('id');
    }

    public function ownsInvoice(Customer $customer, CustomerInvoice $invoice): bool
    {
        return (int) $invoice->customer_id === (int) $customer->id;
    }

    public function ownsServiceReport(Customer $customer, ServiceReport $report): bool
    {
        $report->loadMissing(['serviceVisit.complaint', 'serviceVisit.worksite']);
        $visit = $report->serviceVisit;

        if ($visit === null) {
            return false;
        }

        $ownerId = $visit->complaint?->customer_id ?? $visit->worksite?->customer_id;

        return $ownerId !== null && (int) $ownerId === (int) $customer->id;
    }

    public function ownsDirectBillingDocument(Customer $customer, DirectBillingDocument $document): bool
    {
        return $document->customer_id !== null && (int) $document->customer_id === (int) $customer->id;
    }
}
