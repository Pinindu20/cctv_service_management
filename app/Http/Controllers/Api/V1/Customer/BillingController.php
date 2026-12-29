<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\DirectBillingDocument;
use App\Models\ServiceReport;
use App\Services\CustomerBillingService;
use App\Services\ServiceReportPdfService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class BillingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CustomerBillingService $billingService,
        private readonly ServiceReportPdfService $pdfService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null, 403);

        $header = $this->billingService->getHeaderSummary($customer);
        $currency = $header['currency'];

        $invoices = $this->billingService
            ->invoicesQuery($customer, [])
            ->get()
            ->map(fn (CustomerInvoice $invoice): array => $this->transformInvoice($invoice, $currency))
            ->values();

        $quotations = $this->billingService
            ->getQuotations($customer, [])
            ->map(fn (array $quotation): array => $this->transformQuotation($quotation, $currency))
            ->values();

        $payments = $this->billingService
            ->paymentsQuery($customer, [])
            ->get()
            ->map(fn (CustomerInvoicePayment $payment): array => $this->transformPayment($payment, $currency))
            ->values();

        return $this->successResponse([
            'currency' => $currency,
            'summary' => [
                'invoice_count' => $header['invoice_count'],
                'quotation_count' => $header['quotation_count'],
                'payment_count' => $header['payment_count'],
                'total_invoice_amount' => $header['total_invoice_amount'],
                'total_paid_amount' => $header['total_paid_amount'],
                'total_remaining_amount' => $header['total_remaining_amount'],
                'invoices_only_amount' => $header['invoices_only_amount'],
            ],
            'most_recent_payment' => $this->transformLastPayment($header['last_payment']),
            'existing_outstanding' => $this->transformExistingOutstanding($header['existing_outstanding']),
            'invoices' => $invoices,
            'quotations' => $quotations,
            'existing_payments' => $payments,
        ]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null, 403);

        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'payment_status' => $request->string('payment_status')->trim()->toString(),
            'age_range' => $request->string('age_range')->trim()->toString(),
            'date_from' => $request->string('date_from')->trim()->toString(),
            'date_to' => $request->string('date_to')->trim()->toString(),
        ];

        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));
        $paginator = $this->billingService->invoicesQuery($customer, $filters)->paginate($perPage);
        $currency = $this->billingService->getHeaderSummary($customer)['currency'];

        $items = collect($paginator->items())
            ->map(fn (CustomerInvoice $invoice): array => $this->transformInvoice($invoice, $currency))
            ->values();

        return $this->successResponse($items, 'OK', 200, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'currency' => $currency,
        ]);
    }

    public function quotations(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null, 403);

        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'status' => $request->string('status')->trim()->toString(),
            'source' => $request->string('source')->trim()->toString(),
        ];

        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));
        $page = max(1, (int) $request->integer('page', 1));

        $all = $this->billingService->getQuotations($customer, $filters);
        $total = $all->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currency = $this->billingService->getHeaderSummary($customer)['currency'];

        $items = $all
            ->forPage($page, $perPage)
            ->map(fn (array $quotation): array => $this->transformQuotation($quotation, $currency))
            ->values();

        return $this->successResponse($items, 'OK', 200, [
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $total,
            'currency' => $currency,
        ]);
    }

    public function payments(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null, 403);

        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'payment_type' => $request->string('payment_type')->trim()->toString(),
            'date_from' => $request->string('date_from')->trim()->toString(),
            'date_to' => $request->string('date_to')->trim()->toString(),
        ];

        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));
        $paginator = $this->billingService->paymentsQuery($customer, $filters)->paginate($perPage);
        $header = $this->billingService->getHeaderSummary($customer);
        $currency = $header['currency'];

        $items = collect($paginator->items())
            ->map(fn (CustomerInvoicePayment $payment): array => $this->transformPayment($payment, $currency))
            ->values();

        return $this->successResponse($items, 'OK', 200, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'currency' => $currency,
            'existing_outstanding' => $this->transformExistingOutstanding($header['existing_outstanding']),
            'most_recent_payment' => $this->transformLastPayment($header['last_payment']),
        ]);
    }

    public function downloadInvoicePdf(Request $request, CustomerInvoice $invoice): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsInvoice($customer, $invoice), 403);

        if ($invoice->direct_billing_document_id) {
            $document = $invoice->directBillingDocument()->firstOrFail();

            return $this->pdfService->downloadDirectBillingDocumentResponse($document, 'invoice');
        }

        $report = $invoice->serviceReport()->firstOrFail();

        return $this->pdfService->downloadBillingDocumentResponse($report, 'invoice');
    }

    public function downloadServiceReportQuotationPdf(Request $request, ServiceReport $report): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsServiceReport($customer, $report), 403);

        return $this->pdfService->downloadBillingDocumentResponse($report, 'quotation');
    }

    public function downloadDirectQuotationPdf(Request $request, DirectBillingDocument $document): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsDirectBillingDocument($customer, $document), 403);

        return $this->pdfService->downloadDirectBillingDocumentResponse($document, 'quotation');
    }

    /**
     * @param  array{
     *     amount: float,
     *     paid_amount: float,
     *     remaining_amount: float,
     *     payment_status: string,
     *     payment_status_label: string,
     *     last_paid_at: Carbon|null
     * }  $existing
     * @return array<string, mixed>
     */
    private function transformExistingOutstanding(array $existing): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'amount' => round((float) ($existing['amount'] ?? 0), 2),
            'paid_amount' => round((float) ($existing['paid_amount'] ?? 0), 2),
            'remaining_amount' => round((float) ($existing['remaining_amount'] ?? 0), 2),
            'payment_status' => (string) ($existing['payment_status'] ?? 'paid'),
            'payment_status_label' => (string) ($existing['payment_status_label'] ?? 'Paid'),
            'last_paid_at' => $existing['last_paid_at']?->copy()->timezone($tz)->toIso8601String(),
        ];
    }

    /**
     * @param  array{amount: float, paid_at: Carbon|null, invoice_numbers: list<string>, notes: string|null, is_batch: bool}|null  $lastPayment
     * @return array<string, mixed>|null
     */
    private function transformLastPayment(?array $lastPayment): ?array
    {
        if ($lastPayment === null) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'amount' => round((float) $lastPayment['amount'], 2),
            'paid_at' => $lastPayment['paid_at']?->copy()->timezone($tz)->toIso8601String(),
            'invoice_numbers' => array_values($lastPayment['invoice_numbers'] ?? []),
            'notes' => $lastPayment['notes'] ?? null,
            'is_batch' => (bool) ($lastPayment['is_batch'] ?? false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transformInvoice(CustomerInvoice $invoice, string $currency): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $worksiteName = $invoice->complaint?->worksite?->site_name
            ?? $invoice->serviceReport?->serviceVisit?->worksite?->site_name
            ?? $invoice->directBillingDocument?->worksite?->site_name;

        return [
            'id' => $invoice->id,
            'service_report_id' => $invoice->service_report_id,
            'direct_billing_document_id' => $invoice->direct_billing_document_id,
            'is_direct' => $invoice->direct_billing_document_id !== null,
            'complaint_id' => $invoice->complaint_id,
            'complaint_number' => $invoice->complaint?->complaint_number,
            'report_number' => $invoice->serviceReport?->report_number,
            'title' => $invoice->complaint?->title ?? $invoice->directBillingDocument?->title,
            'worksite_name' => $worksiteName,
            'invoice_number' => $invoice->invoice_number,
            'issued_at' => $invoice->issued_at?->copy()->timezone($tz)->toIso8601String(),
            'age_days' => $invoice->ageDays(),
            'age_label' => $invoice->ageLabel(),
            'currency' => $currency,
            'invoice_amount' => round((float) $invoice->invoice_amount, 2),
            'paid_amount' => round((float) $invoice->paid_amount, 2),
            'remaining_amount' => round((float) $invoice->remaining_amount, 2),
            'payment_status' => $invoice->payment_status,
            'payment_status_label' => $invoice->paymentStatusLabel(),
            'last_paid_at' => $invoice->last_paid_at?->copy()->timezone($tz)->toIso8601String(),
            'payments_count' => (int) ($invoice->payments_count ?? $invoice->payments->count()),
            'pdf_url' => ($invoice->direct_billing_document_id || $invoice->service_report_id)
                ? route('api.v1.customer.billing.invoices.pdf', $invoice)
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $quotation
     * @return array<string, mixed>
     */
    private function transformQuotation(array $quotation, string $currency): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $issuedAt = $quotation['issued_at'] instanceof Carbon
            ? $quotation['issued_at']->copy()->timezone($tz)->toIso8601String()
            : null;

        $pdfUrl = $quotation['source'] === 'direct_billing'
            ? route('api.v1.customer.billing.quotations.direct.pdf', $quotation['id'])
            : route('api.v1.customer.billing.quotations.service-report.pdf', $quotation['id']);

        return [
            'key' => $quotation['key'],
            'source' => $quotation['source'],
            'source_label' => $quotation['source_label'],
            'id' => $quotation['id'],
            'quotation_number' => $quotation['quotation_number'],
            'issued_at' => $issuedAt,
            'currency' => $currency,
            'materials_subtotal' => round((float) $quotation['materials_subtotal'], 2),
            'expenses_subtotal' => round((float) $quotation['expenses_subtotal'], 2),
            'total_amount' => round((float) $quotation['total_amount'], 2),
            'title' => $quotation['title'],
            'reference_number' => $quotation['reference_number'],
            'report_number' => $quotation['report_number'],
            'complaint_id' => $quotation['complaint_id'],
            'complaint_number' => $quotation['complaint_number'],
            'worksite_name' => $quotation['worksite_name'],
            'has_invoice' => (bool) $quotation['has_invoice'],
            'invoice_number' => $quotation['invoice_number'],
            'status' => $quotation['status'],
            'status_label' => $quotation['status_label'],
            'pdf_url' => $pdfUrl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transformPayment(CustomerInvoicePayment $payment, string $currency): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $isExistingOutstanding = $payment->customer_invoice_id === null;

        return [
            'id' => $payment->id,
            'customer_invoice_id' => $payment->customer_invoice_id,
            'is_existing_outstanding' => $isExistingOutstanding,
            'invoice_number' => $payment->invoice?->invoice_number,
            'applied_to_label' => $isExistingOutstanding
                ? 'Existing Outstanding'
                : ($payment->invoice?->invoice_number ?? 'Invoice'),
            'settlement_batch_id' => $payment->settlement_batch_id,
            'is_batch_settlement' => $payment->settlement_batch_id !== null,
            'currency' => $currency,
            'amount' => round((float) $payment->amount, 2),
            'paid_at' => $payment->paid_at?->copy()->timezone($tz)->toIso8601String(),
            'notes' => $payment->notes,
            'recorded_by' => $payment->recordedBy?->name,
        ];
    }
}
