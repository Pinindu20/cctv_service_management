<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Technician\StoreDirectBillingDocumentRequest;
use App\Models\DirectBillingDocument;
use App\Models\DirectBillingExpense;
use App\Models\DirectBillingMaterial;
use App\Services\CompanyDetailService;
use App\Services\DirectBillingService;
use App\Services\ServiceReportPdfService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DirectBillingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly DirectBillingService $billingService,
        private readonly CompanyDetailService $companyDetailService,
        private readonly ServiceReportPdfService $pdfService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'document_type' => $request->string('document_type')->trim()->toString(),
            'customer_mode' => $request->string('customer_mode')->trim()->toString(),
            'customer_id' => $request->integer('customer_id') ?: null,
        ];

        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));
        $paginator = $this->billingService->listDocuments($filters)->paginate($perPage);
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        $items = collect($paginator->items())
            ->map(fn (DirectBillingDocument $doc) => $this->transformDocument($doc, $currency))
            ->values();

        return $this->successResponse($items, 'OK', 200, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'currency' => $currency,
        ]);
    }

    public function store(StoreDirectBillingDocumentRequest $request): JsonResponse
    {
        try {
            $document = $this->billingService->createDocument($request->validated(), $request->user());
        } catch (DomainException $e) {
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }

        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';
        $label = $document->billingDocumentLabel($request->input('document_type'));
        $number = $document->documentNumberFor($request->input('document_type'));

        return $this->createdResponse(
            $this->transformDocument($document, $currency),
            "{$label} {$number} created successfully."
        );
    }

    public function show(DirectBillingDocument $document): JsonResponse
    {
        $document->load([
            'customer.user',
            'worksite',
            'technician.user',
            'materials',
            'expenses',
            'customerInvoice',
        ]);
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        return $this->successResponse($this->transformDocument($document, $currency));
    }

    public function update(StoreDirectBillingDocumentRequest $request, DirectBillingDocument $document): JsonResponse
    {
        try {
            $updated = $this->billingService->updateDocument($document, $request->validated(), $request->user());
        } catch (DomainException $e) {
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }

        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        return $this->successResponse(
            $this->transformDocument($updated, $currency),
            'Direct billing document updated successfully.'
        );
    }

    public function generateDocument(Request $request, DirectBillingDocument $document): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:quotation,invoice'],
        ]);

        try {
            $updated = $this->billingService->generateDocumentType($document, $validated['type'], $request->user());
        } catch (DomainException $e) {
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }

        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';
        $label = $updated->billingDocumentLabel($validated['type']);
        $number = $updated->documentNumberFor($validated['type']);

        return $this->successResponse(
            $this->transformDocument($updated, $currency),
            "{$label} {$number} generated."
        );
    }

    public function downloadPdf(Request $request, DirectBillingDocument $document): Response
    {
        return $this->pdfService->downloadDirectBillingDocumentResponse($document, $request->query('type'));
    }

    /**
     * @return array<string, mixed>
     */
    private function transformDocument(DirectBillingDocument $document, string $currency): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $invoice = $document->customerInvoice;

        return [
            'id' => $document->id,
            'customer_mode' => $document->customer_mode,
            'customer_id' => $document->customer_id,
            'customer_code' => $document->customer?->customer_code,
            'worksite_id' => $document->worksite_id,
            'worksite_name' => $document->worksite?->site_name,
            'customer_name' => $document->customer_name,
            'customer_phone' => $document->customer_phone,
            'customer_email' => $document->customer_email,
            'customer_address' => $document->customer_address,
            'title' => $document->title,
            'notes' => $document->notes,
            'document_type' => $document->document_type,
            'has_quotation' => $document->hasQuotation(),
            'has_invoice' => $document->hasInvoice(),
            'quotation_number' => $document->quotation_number,
            'quotation_generated_at' => $document->quotation_generated_at?->copy()->timezone($tz)->toIso8601String(),
            'invoice_number' => $document->invoice_number,
            'invoice_generated_at' => $document->invoice_generated_at?->copy()->timezone($tz)->toIso8601String(),
            'materials_subtotal' => round((float) $document->materials_subtotal, 2),
            'expenses_subtotal' => round((float) $document->expenses_subtotal, 2),
            'grand_total' => round((float) $document->grand_total, 2),
            'currency' => $currency,
            'issued_at' => $document->issued_at?->copy()->timezone($tz)->toIso8601String(),
            'technician_name' => $document->technician?->user?->name,
            'customer_invoice' => $invoice ? [
                'id' => $invoice->id,
                'invoice_amount' => round((float) $invoice->invoice_amount, 2),
                'paid_amount' => round((float) $invoice->paid_amount, 2),
                'remaining_amount' => round((float) $invoice->remaining_amount, 2),
                'payment_status' => $invoice->payment_status,
                'payment_status_label' => $invoice->paymentStatusLabel(),
            ] : null,
            'materials' => $document->materials->map(fn (DirectBillingMaterial $m) => [
                'id' => $m->id,
                'material_id' => $m->material_id,
                'material_name' => $m->material_name,
                'part_code' => $m->part_code,
                'quantity' => (float) $m->quantity,
                'unit' => $m->unit,
                'unit_cost' => round((float) $m->unit_cost, 2),
                'line_total' => round((float) $m->line_total, 2),
                'notes' => $m->notes,
            ])->values()->all(),
            'expenses' => $document->expenses->map(fn (DirectBillingExpense $e) => [
                'id' => $e->id,
                'expense_id' => $e->expense_id,
                'expense_name' => $e->expense_name,
                'price' => round((float) $e->price, 2),
                'notes' => $e->notes,
            ])->values()->all(),
            'quotation_pdf_url' => $document->hasQuotation()
                ? route('api.v1.technician.direct-billing.pdf', ['document' => $document->id, 'type' => 'quotation'])
                : null,
            'invoice_pdf_url' => $document->hasInvoice()
                ? route('api.v1.technician.direct-billing.pdf', ['document' => $document->id, 'type' => 'invoice'])
                : null,
        ];
    }
}
