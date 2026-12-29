<?php

namespace App\Services;

use App\Models\CustomerInvoice;
use App\Models\DirectBillingDocument;
use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DompdfWrapper;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ServiceReportPdfService
{
    public function __construct(
        private readonly StorageService $storageService,
        private readonly CompanyDetailService $companyDetailService,
        private readonly CustomerInvoiceService $customerInvoiceService,
        private readonly BankDetailService $bankDetailService,
    ) {}

    public function buildPdf(ServiceReport $report): DompdfWrapper
    {
        $report->load([
            'serviceVisit.worksite.district',
            'serviceVisit.worksite.town',
            'serviceVisit.complaint.customer.user',
            'serviceVisit.complaint.category',
            'serviceVisit.complaint.serviceType',
            'serviceVisit.complaint.priority',
            'technician.user',
            'technician.position',
            'attachments',
            'materials',
            'expenses',
        ]);

        $company = $this->companyDetailService->current();
        $companyLogoDataUri = $this->companyDetailService->logoDataUri($company);

        $beforeImages = $this->encodeAttachments(
            $report->attachments->where('photo_category', 'before')->values()
        );
        $afterImages = $this->encodeAttachments(
            $report->attachments->where('photo_category', 'after')->values()
        );
        $signatureDataUri = $this->encodePrivateFile(
            $this->storageService->privateDisk(),
            $report->customer_signature_path,
            'image/png'
        );

        return Pdf::loadView('reports.pdf', [
            'report' => $report,
            'visit' => $report->serviceVisit,
            'complaint' => $report->serviceVisit?->complaint,
            'customer' => $report->serviceVisit?->complaint?->customer,
            'worksite' => $report->serviceVisit?->worksite,
            'technician' => $report->technician,
            'beforeImages' => $beforeImages,
            'afterImages' => $afterImages,
            'signatureDataUri' => $signatureDataUri,
            'company' => $company,
            'companyLogoDataUri' => $companyLogoDataUri,
            'companyName' => $company->company_name,
            'tz' => config('app.timezone', 'Asia/Colombo'),
        ])->setPaper('a4', 'portrait');
    }

    public function downloadResponse(ServiceReport $report): Response
    {
        $filename = ($report->report_number ?: 'service-report').'.pdf';

        return $this->buildPdf($report)->download($filename);
    }

    public function buildBillingDocumentPdf(ServiceReport $report, ?string $type = null): DompdfWrapper
    {
        $resolvedType = $report->resolvedDocumentType($type);
        abort_unless($resolvedType !== null, 404, 'The requested quotation or invoice has not been generated for this service report.');

        $documentNumber = $report->documentNumberFor($resolvedType);
        $issuedAt = $report->documentGeneratedAtFor($resolvedType);

        $report->load([
            'serviceVisit.worksite.district',
            'serviceVisit.worksite.town',
            'serviceVisit.complaint.customer.user',
            'serviceVisit.complaint.category',
            'serviceVisit.complaint.serviceType',
            'serviceVisit.complaint.priority',
            'technician.user',
            'technician.position',
            'materials',
            'expenses',
        ]);

        $company = $this->companyDetailService->current();
        $companyLogoDataUri = $this->companyDetailService->logoDataUri($company);

        $isInvoice = $resolvedType === 'invoice';
        $materialsTotal = $report->materialsTotal();
        $expensesTotal = $report->expensesTotal();
        $grandTotal = round($materialsTotal + $expensesTotal, 2);

        $customer = $report->serviceVisit?->complaint?->customer;
        $paymentHistory = null;
        if ($isInvoice && $customer !== null) {
            $currentInvoice = CustomerInvoice::query()
                ->where('service_report_id', $report->id)
                ->first();
            if ($currentInvoice === null && $documentNumber) {
                $currentInvoice = CustomerInvoice::query()
                    ->where('customer_id', $customer->id)
                    ->where('invoice_number', $documentNumber)
                    ->first();
            }

            $paymentHistory = $this->customerInvoiceService->getInvoicePaymentHistorySummary(
                $customer,
                $currentInvoice,
                $grandTotal
            );
        }

        return Pdf::loadView('reports.billing-document-pdf', [
            'report' => $report,
            'visit' => $report->serviceVisit,
            'complaint' => $report->serviceVisit?->complaint,
            'customer' => $customer,
            'worksite' => $report->serviceVisit?->worksite,
            'technician' => $report->technician,
            'company' => $company,
            'companyLogoDataUri' => $companyLogoDataUri,
            'currency' => $company->currency_symbol ?: 'LKR',
            'documentType' => $resolvedType,
            'documentLabel' => $isInvoice ? 'INVOICE' : 'QUOTATION',
            'documentNumber' => $documentNumber,
            'issuedAt' => $issuedAt,
            'terms' => $isInvoice ? $company->invoice_terms : $company->quotation_terms,
            'materialsTotal' => $materialsTotal,
            'expensesTotal' => $expensesTotal,
            'grandTotal' => $grandTotal,
            'paymentHistory' => $paymentHistory,
            'defaultBankDetail' => $isInvoice ? $this->bankDetailService->defaultForCompany($company) : null,
            'tz' => config('app.timezone', 'Asia/Colombo'),
        ])->setPaper('a4', 'portrait');
    }

    public function previewBillingDocumentResponse(ServiceReport $report, ?string $type = null): Response
    {
        $resolvedType = $report->resolvedDocumentType($type);
        abort_unless($resolvedType !== null, 404, 'The requested quotation or invoice has not been generated for this service report.');
        $filename = ($report->documentNumberFor($resolvedType) ?: 'billing-document').'.pdf';

        return $this->buildBillingDocumentPdf($report, $resolvedType)->stream($filename);
    }

    public function downloadBillingDocumentResponse(ServiceReport $report, ?string $type = null): Response
    {
        $resolvedType = $report->resolvedDocumentType($type);
        abort_unless($resolvedType !== null, 404, 'The requested quotation or invoice has not been generated for this service report.');
        $filename = ($report->documentNumberFor($resolvedType) ?: 'billing-document').'.pdf';

        return $this->buildBillingDocumentPdf($report, $resolvedType)->download($filename);
    }

    public function buildDirectBillingDocumentPdf(DirectBillingDocument $document, ?string $type = null): DompdfWrapper
    {
        $resolvedType = $document->resolvedDocumentType($type);
        abort_unless($resolvedType !== null, 404, 'The requested quotation or invoice has not been generated for this record.');

        $documentNumber = $document->documentNumberFor($resolvedType);
        $issuedAt = $document->documentGeneratedAtFor($resolvedType);

        $document->load([
            'customer.user',
            'worksite',
            'technician.user',
            'createdBy',
            'materials',
            'expenses',
        ]);

        $company = $this->companyDetailService->current();
        $companyLogoDataUri = $this->companyDetailService->logoDataUri($company);

        $isInvoice = $resolvedType === 'invoice';
        $materialsTotal = $document->materialsTotal();
        $expensesTotal = $document->expensesTotal();
        $grandTotal = round($materialsTotal + $expensesTotal, 2);

        $customer = $document->customer;
        $paymentHistory = null;
        if ($isInvoice && $customer !== null) {
            $currentInvoice = CustomerInvoice::query()
                ->where('direct_billing_document_id', $document->id)
                ->first();
            if ($currentInvoice === null && $documentNumber) {
                $currentInvoice = CustomerInvoice::query()
                    ->where('customer_id', $customer->id)
                    ->where('invoice_number', $documentNumber)
                    ->first();
            }

            $paymentHistory = $this->customerInvoiceService->getInvoicePaymentHistorySummary(
                $customer,
                $currentInvoice,
                $grandTotal
            );
        }

        return Pdf::loadView('reports.direct-billing-document-pdf', [
            'document' => $document,
            'customer' => $customer,
            'worksite' => $document->worksite,
            'technician' => $document->technician,
            'company' => $company,
            'companyLogoDataUri' => $companyLogoDataUri,
            'currency' => $company->currency_symbol ?: 'LKR',
            'documentType' => $resolvedType,
            'documentLabel' => $isInvoice ? 'INVOICE' : 'QUOTATION',
            'documentNumber' => $documentNumber,
            'issuedAt' => $issuedAt,
            'terms' => $isInvoice ? $company->invoice_terms : $company->quotation_terms,
            'materialsTotal' => $materialsTotal,
            'expensesTotal' => $expensesTotal,
            'grandTotal' => $grandTotal,
            'paymentHistory' => $paymentHistory,
            'defaultBankDetail' => $isInvoice ? $this->bankDetailService->defaultForCompany($company) : null,
            'tz' => config('app.timezone', 'Asia/Colombo'),
        ])->setPaper('a4', 'portrait');
    }

    public function previewDirectBillingDocumentResponse(DirectBillingDocument $document, ?string $type = null): Response
    {
        $resolvedType = $document->resolvedDocumentType($type);
        abort_unless($resolvedType !== null, 404, 'The requested quotation or invoice has not been generated for this record.');
        $filename = ($document->documentNumberFor($resolvedType) ?: 'direct-billing').'.pdf';

        return $this->buildDirectBillingDocumentPdf($document, $resolvedType)->stream($filename);
    }

    public function downloadDirectBillingDocumentResponse(DirectBillingDocument $document, ?string $type = null): Response
    {
        $resolvedType = $document->resolvedDocumentType($type);
        abort_unless($resolvedType !== null, 404, 'The requested quotation or invoice has not been generated for this record.');
        $filename = ($document->documentNumberFor($resolvedType) ?: 'direct-billing').'.pdf';

        return $this->buildDirectBillingDocumentPdf($document, $resolvedType)->download($filename);
    }

    /**
     * @param  Collection<int, ServiceReportAttachment>  $attachments
     * @return list<array{original_name: string, caption: ?string, data_uri: string}>
     */
    private function encodeAttachments(Collection $attachments): array
    {
        $encoded = [];

        foreach ($attachments as $attachment) {
            $dataUri = $this->encodePrivateFile(
                $attachment->disk ?: $this->storageService->privateDisk(),
                $attachment->file_path,
                $attachment->mime_type ?: 'image/jpeg'
            );

            if ($dataUri !== null) {
                $encoded[] = [
                    'original_name' => $attachment->original_name,
                    'caption' => $attachment->caption,
                    'data_uri' => $dataUri,
                ];
            }
        }

        return $encoded;
    }

    private function encodePrivateFile(string $disk, ?string $path, string $mime): ?string
    {
        if (! $path || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        $bytes = Storage::disk($disk)->get($path);
        if ($bytes === null || $bytes === '') {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }
}
