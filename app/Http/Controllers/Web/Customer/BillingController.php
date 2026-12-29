<?php

namespace App\Http\Controllers\Web\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerInvoice;
use App\Models\DirectBillingDocument;
use App\Models\ServiceReport;
use App\Services\CustomerBillingService;
use App\Services\ServiceReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(
        private readonly CustomerBillingService $billingService,
        private readonly ServiceReportPdfService $pdfService,
    ) {}

    public function index(Request $request): View
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null, 403);

        $requestedTab = $request->string('tab')->trim()->toString();
        $activeTab = in_array($requestedTab, ['invoices', 'quotations', 'payments'], true)
            ? $requestedTab
            : 'invoices';

        $header = $this->billingService->getHeaderSummary($customer);

        $invoiceFilters = [
            'search' => $request->string('invoice_search')->trim()->toString(),
            'payment_status' => $request->string('invoice_status')->trim()->toString(),
            'age_range' => $request->string('invoice_age_range')->trim()->toString(),
            'date_from' => $request->string('invoice_date_from')->trim()->toString(),
            'date_to' => $request->string('invoice_date_to')->trim()->toString(),
        ];

        $quotationFilters = [
            'search' => $request->string('quotation_search')->trim()->toString(),
            'status' => $request->string('quotation_status')->trim()->toString(),
            'source' => $request->string('quotation_source')->trim()->toString(),
        ];

        $paymentFilters = [
            'search' => $request->string('payment_search')->trim()->toString(),
            'payment_type' => $request->string('payment_type')->trim()->toString(),
            'date_from' => $request->string('payment_date_from')->trim()->toString(),
            'date_to' => $request->string('payment_date_to')->trim()->toString(),
        ];

        $invoices = $this->billingService
            ->invoicesQuery($customer, $invoiceFilters)
            ->paginate(15, ['*'], 'invoices_page')
            ->withQueryString();

        $quotations = $this->billingService->getQuotations($customer, $quotationFilters);

        $payments = $this->billingService
            ->paymentsQuery($customer, $paymentFilters)
            ->paginate(15, ['*'], 'payments_page')
            ->withQueryString();

        return view('customer.billing.index', compact(
            'customer',
            'header',
            'activeTab',
            'invoices',
            'quotations',
            'payments',
            'invoiceFilters',
            'quotationFilters',
            'paymentFilters',
        ));
    }

    public function previewInvoice(Request $request, CustomerInvoice $invoice): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsInvoice($customer, $invoice), 403);

        if ($invoice->direct_billing_document_id) {
            $document = $invoice->directBillingDocument()->firstOrFail();

            return $this->pdfService->previewDirectBillingDocumentResponse($document, 'invoice');
        }

        $report = $invoice->serviceReport()->firstOrFail();

        return $this->pdfService->previewBillingDocumentResponse($report, 'invoice');
    }

    public function downloadInvoice(Request $request, CustomerInvoice $invoice): Response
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

    public function previewServiceReportQuotation(Request $request, ServiceReport $report): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsServiceReport($customer, $report), 403);

        return $this->pdfService->previewBillingDocumentResponse($report, 'quotation');
    }

    public function downloadServiceReportQuotation(Request $request, ServiceReport $report): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsServiceReport($customer, $report), 403);

        return $this->pdfService->downloadBillingDocumentResponse($report, 'quotation');
    }

    public function previewDirectQuotation(Request $request, DirectBillingDocument $document): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsDirectBillingDocument($customer, $document), 403);

        return $this->pdfService->previewDirectBillingDocumentResponse($document, 'quotation');
    }

    public function downloadDirectQuotation(Request $request, DirectBillingDocument $document): Response
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer !== null && $this->billingService->ownsDirectBillingDocument($customer, $document), 403);

        return $this->pdfService->downloadDirectBillingDocumentResponse($document, 'quotation');
    }
}
