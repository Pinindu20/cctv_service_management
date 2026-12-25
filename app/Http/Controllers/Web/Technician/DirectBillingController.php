<?php

namespace App\Http\Controllers\Web\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Technician\StoreDirectBillingDocumentRequest;
use App\Models\Customer;
use App\Models\DirectBillingDocument;
use App\Services\CompanyDetailService;
use App\Services\DirectBillingService;
use App\Services\ExpenseService;
use App\Services\MaterialService;
use App\Services\ServiceReportPdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class DirectBillingController extends Controller
{
    public function __construct(
        private readonly DirectBillingService $billingService,
        private readonly MaterialService $materialService,
        private readonly ExpenseService $expenseService,
        private readonly CompanyDetailService $companyDetailService,
        private readonly ServiceReportPdfService $pdfService,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'document_type' => $request->string('document_type')->trim()->toString(),
            'customer_mode' => $request->string('customer_mode')->trim()->toString(),
        ];

        $documents = $this->billingService->listDocuments($filters)
            ->paginate(20)
            ->withQueryString();

        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';
        $tz = config('app.timezone', 'Asia/Colombo');

        return view('technician.billing.index', compact(
            'documents',
            'filters',
            'currency',
            'tz',
        ));
    }

    public function create(Request $request): View
    {
        $preselectedCustomerId = $request->integer('customer_id') ?: null;

        return view('technician.billing.form', [
            'document' => null,
            'customers' => $this->customerOptions(),
            'materials' => $this->materialService->listActive(),
            'expenses' => $this->expenseService->listActive(),
            'currency' => $this->companyDetailService->current()->currency_symbol ?: 'LKR',
            'preselectedCustomerId' => $preselectedCustomerId,
        ]);
    }

    public function store(StoreDirectBillingDocumentRequest $request): RedirectResponse
    {
        try {
            $document = $this->billingService->createDocument($request->validated(), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['billing' => $e->getMessage()])->with('error', $e->getMessage())->withInput();
        }

        $docType = $document->resolvedDocumentType($request->input('document_type')) ?? $document->document_type;
        $label = $document->billingDocumentLabel($docType);
        $number = $document->documentNumberFor($docType);

        return redirect()
            ->route('technician.billing.index')
            ->with('success', "{$label} {$number} created successfully.")
            ->with('billing_preview', $this->buildPreviewPayload($document, $docType));
    }

    public function edit(DirectBillingDocument $document): View
    {
        $document->load(['customer.user', 'worksite', 'materials', 'expenses', 'customerInvoice']);

        return view('technician.billing.form', [
            'document' => $document,
            'customers' => $this->customerOptions(),
            'materials' => $this->materialService->listActive(),
            'expenses' => $this->expenseService->listActive(),
            'currency' => $this->companyDetailService->current()->currency_symbol ?: 'LKR',
            'preselectedCustomerId' => $document->customer_id,
        ]);
    }

    public function update(StoreDirectBillingDocumentRequest $request, DirectBillingDocument $document): RedirectResponse
    {
        try {
            $updated = $this->billingService->updateDocument($document, $request->validated(), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['billing' => $e->getMessage()])->with('error', $e->getMessage())->withInput();
        }

        $docType = $updated->resolvedDocumentType();
        $label = $updated->billingDocumentLabel($docType);
        $number = $updated->documentNumberFor($docType);

        return redirect()
            ->route('technician.billing.index')
            ->with('success', "{$label} {$number} updated successfully.")
            ->with('billing_preview', $this->buildPreviewPayload($updated, $docType));
    }

    public function generateDocument(Request $request, DirectBillingDocument $document): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:quotation,invoice'],
        ]);

        try {
            $updated = $this->billingService->generateDocumentType($document, $validated['type'], $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $label = $updated->billingDocumentLabel($validated['type']);
        $number = $updated->documentNumberFor($validated['type']);

        return redirect()
            ->route('technician.billing.index')
            ->with('success', "{$label} {$number} generated.")
            ->with('billing_preview', $this->buildPreviewPayload($updated, $validated['type']));
    }

    public function previewPdf(Request $request, DirectBillingDocument $document): Response
    {
        return $this->pdfService->previewDirectBillingDocumentResponse($document, $request->query('type'));
    }

    public function downloadPdf(Request $request, DirectBillingDocument $document): Response
    {
        return $this->pdfService->downloadDirectBillingDocumentResponse($document, $request->query('type'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function customerOptions(): array
    {
        return Customer::query()
            ->with([
                'user:id,name,email,phone,is_active',
                'worksites:id,customer_id,site_code,site_name,address_line_1',
            ])
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->orderBy('customer_code')
            ->get()
            ->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'name' => $customer->user?->name ?? 'Customer',
                'phone' => $customer->user?->phone ?? '',
                'email' => $customer->user?->email ?? '',
                'billing_address' => $customer->billing_address ?? '',
                'worksites' => $customer->worksites->map(fn ($w) => [
                    'id' => $w->id,
                    'site_code' => $w->site_code,
                    'site_name' => $w->site_name,
                    'address_line_1' => $w->address_line_1 ?? '',
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPreviewPayload(DirectBillingDocument $document, ?string $docType): array
    {
        $resolved = $document->resolvedDocumentType($docType) ?? 'invoice';

        return [
            'type' => $resolved,
            'label' => $document->billingDocumentLabel($resolved),
            'number' => $document->documentNumberFor($resolved),
            'preview_url' => route('technician.billing.preview', ['document' => $document, 'type' => $resolved]),
            'download_url' => route('technician.billing.download', ['document' => $document, 'type' => $resolved]),
            'can_edit' => false,
            'can_create_invoice' => $resolved === 'quotation' && ! $document->hasInvoice(),
            'create_invoice_url' => route('technician.billing.generate', ['document' => $document]),
        ];
    }
}
