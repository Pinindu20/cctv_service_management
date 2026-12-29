<?php

namespace App\Http\Controllers\Web\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordCustomerInvoicePaymentRequest;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Services\CompanyDetailService;
use App\Services\CustomerInvoiceService;
use App\Services\ServiceReportPdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CustomerOutstandingController extends Controller
{
    public function __construct(
        private readonly CustomerInvoiceService $invoiceService,
        private readonly CompanyDetailService $companyDetailService,
        private readonly ServiceReportPdfService $pdfService,
    ) {}

    public function show(Request $request, Customer $customer): View
    {
        Gate::authorize('view', $customer);

        $customer->loadMissing('user');

        $filters = [
            'age_range' => $request->string('age_range')->trim()->toString(),
            'payment_status' => $request->string('payment_status')->trim()->toString(),
            'date_from' => $request->string('date_from')->trim()->toString(),
            'date_to' => $request->string('date_to')->trim()->toString(),
            'search' => $request->string('search')->trim()->toString(),
        ];

        $query = $this->invoiceService->filterCustomerInvoicesQuery($customer, $filters);
        $summary = $this->invoiceService->summarizeInvoices(clone $query, $customer, $filters);
        $existingOutstanding = $this->invoiceService->formatExistingOutstanding($customer);
        $overallRemaining = $this->invoiceService->getOverallRemainingAmount($customer);
        $lastPayment = $this->invoiceService->getLatestPaymentSummary($customer);

        $invoices = $query
            ->with(['serviceReport', 'directBillingDocument', 'serviceVisit', 'complaint', 'payments.recordedBy'])
            ->paginate(20)
            ->withQueryString();

        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';
        $routePrefix = 'technician';

        return view('admin.customers.outstanding', compact(
            'customer',
            'invoices',
            'summary',
            'existingOutstanding',
            'overallRemaining',
            'lastPayment',
            'filters',
            'currency',
            'routePrefix',
        ));
    }

    public function recordExistingPayment(
        RecordCustomerInvoicePaymentRequest $request,
        Customer $customer
    ): RedirectResponse {
        Gate::authorize('view', $customer);

        $validated = $request->validated();
        $amount = (float) $validated['amount'];
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        try {
            $this->invoiceService->recordExistingOutstandingPayment(
                $customer,
                $amount,
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (DomainException $e) {
            return back()
                ->withErrors(['payment_existing' => $e->getMessage()])
                ->with('error', $e->getMessage())
                ->withInput();
        }

        return back()->with(
            'success',
            "Payment of {$currency} ".number_format($amount, 2).' recorded for Existing Outstanding.'
        );
    }

    public function settleOutstanding(
        RecordCustomerInvoicePaymentRequest $request,
        Customer $customer
    ): RedirectResponse {
        Gate::authorize('view', $customer);

        $validated = $request->validated();
        $amount = (float) $validated['amount'];
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        try {
            $result = $this->invoiceService->settleOutstanding(
                $customer,
                $amount,
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (DomainException $e) {
            return back()
                ->withErrors(['settle_amount' => $e->getMessage()])
                ->with('error', $e->getMessage())
                ->withInput();
        }

        $details = collect($result['allocations'])
            ->map(fn (array $a): string => "{$a['invoice_number']} ({$a['payment_status_label']})")
            ->implode(', ');

        return back()->with(
            'success',
            "Auto-settled {$currency} ".number_format($result['total_allocated'], 2)." across {$result['settled_count']} invoice(s): {$details}."
        );
    }

    public function recordPayment(
        RecordCustomerInvoicePaymentRequest $request,
        Customer $customer,
        CustomerInvoice $invoice
    ): RedirectResponse {
        abort_unless((int) $invoice->customer_id === (int) $customer->id, 404);

        $validated = $request->validated();
        $amount = (float) $validated['amount'];
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        try {
            $updated = $this->invoiceService->recordPayment(
                $invoice,
                $amount,
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (DomainException $e) {
            return back()
                ->withErrors(["payment_{$invoice->id}" => $e->getMessage()])
                ->with('error', $e->getMessage())
                ->withInput();
        }

        return back()->with(
            'success',
            "Payment of {$currency} ".number_format($amount, 2)." recorded for {$updated->invoice_number}."
        );
    }

    public function previewInvoice(Customer $customer, CustomerInvoice $invoice): Response
    {
        abort_unless((int) $invoice->customer_id === (int) $customer->id, 404);

        if ($invoice->direct_billing_document_id) {
            $document = $invoice->directBillingDocument()->firstOrFail();

            return $this->pdfService->previewDirectBillingDocumentResponse($document, 'invoice');
        }

        $report = $invoice->serviceReport()->firstOrFail();
        Gate::authorize('downloadBillingDocument', $report);

        return $this->pdfService->previewBillingDocumentResponse($report, 'invoice');
    }

    public function downloadInvoice(Customer $customer, CustomerInvoice $invoice): Response
    {
        abort_unless((int) $invoice->customer_id === (int) $customer->id, 404);

        if ($invoice->direct_billing_document_id) {
            $document = $invoice->directBillingDocument()->firstOrFail();

            return $this->pdfService->downloadDirectBillingDocumentResponse($document, 'invoice');
        }

        $report = $invoice->serviceReport()->firstOrFail();
        Gate::authorize('downloadBillingDocument', $report);

        return $this->pdfService->downloadBillingDocumentResponse($report, 'invoice');
    }
}
