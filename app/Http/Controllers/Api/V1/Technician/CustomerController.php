<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordCustomerInvoicePaymentRequest;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\ServiceVisit;
use App\Services\AdminCustomerService;
use App\Services\CompanyDetailService;
use App\Services\CustomerInvoiceService;
use App\Services\UserManagementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AdminCustomerService $customerService,
        private readonly UserManagementService $userManagementService,
        private readonly CustomerInvoiceService $invoiceService,
        private readonly CompanyDetailService $companyDetailService,
    ) {}

    // public function index(Request $request): JsonResponse
    // {
    //     $this->authorize('viewAny', Customer::class);

    //     $search = trim($request->string('search')->toString());
    //     $type = $request->string('customer_type')->toString();
    //     $status = $request->string('status')->toString();
    //     $districtId = $request->string('district_id')->toString();
    //     $perPage = min(50, max(5, (int) $request->input('per_page', 15)));

    //     $paginator = Customer::query()
    //         ->with(['user:id,name,email,phone,is_active'])
    //         ->withCount(['worksites', 'complaints', 'invoices'])
    //         ->withSum('invoices', 'remaining_amount')
    //         ->when($search !== '', function ($query) use ($search): void {
    //             $query->where(function ($sub) use ($search): void {
    //                 $sub->where('customer_code', 'like', "%{$search}%")
    //                     ->orWhere('company_name', 'like', "%{$search}%")
    //                     ->orWhereHas('user', function ($u) use ($search): void {
    //                         $u->where('name', 'like', "%{$search}%")
    //                             ->orWhere('email', 'like', "%{$search}%")
    //                             ->orWhere('phone', 'like', "%{$search}%");
    //                     });
    //             });
    //         })
    //         ->when($type !== '', fn ($q) => $q->where('customer_type', $type))
    //         ->when($status === 'active', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', true)))
    //         ->when($status === 'inactive', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', false)))
    //         ->when($districtId !== '', fn ($q) => $q->whereHas('worksites', fn ($w) => $w->where('district_id', $districtId)))
    //         ->latest()
    //         ->paginate($perPage)
    //         ->withQueryString();

    //     $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

    //     $items = collect($paginator->items())
    //         ->map(fn (Customer $customer) => $this->transformCustomerSummary($customer, $currency))
    //         ->values();

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'OK',
    //         'data' => $items,
    //         'meta' => [
    //             'current_page' => $paginator->currentPage(),
    //             'last_page' => $paginator->lastPage(),
    //             'per_page' => $paginator->perPage(),
    //             'total' => $paginator->total(),
    //             'currency' => $currency,
    //         ],
    //     ]);
    // }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $search = trim($request->string('search')->toString());
        $type = $request->string('customer_type')->toString();
        $status = $request->string('status')->toString();
        $districtId = $request->string('district_id')->toString();

        $customers = Customer::query()
            ->with(['user:id,name,email,phone,is_active'])
            ->withCount(['worksites', 'complaints', 'invoices'])
            ->withSum('invoices', 'remaining_amount')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('customer_code', 'like', "%{$search}%")
                        ->orWhere('company_name', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($u) use ($search): void {
                            $u->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            })
            ->when($type !== '', fn ($q) =>
                $q->where('customer_type', $type)
            )
            ->when($status === 'active', fn ($q) =>
                $q->whereHas('user', fn ($u) => $u->where('is_active', true))
            )
            ->when($status === 'inactive', fn ($q) =>
                $q->whereHas('user', fn ($u) => $u->where('is_active', false))
            )
            ->when($districtId !== '', fn ($q) =>
                $q->whereHas('worksites', fn ($w) => $w->where('district_id', $districtId))
            )
            ->latest()
            ->get();

        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        $items = $customers
            ->map(fn (Customer $customer) => $this->transformCustomerSummary($customer, $currency))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $items,
            'meta' => [
                'total' => $items->count(),
                'currency' => $currency,
            ],
        ]);
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $this->authorize('create', Customer::class);

        $customer = $this->customerService->createCustomer($request->validated());
        $customer->loadCount(['worksites', 'complaints', 'invoices'])
            ->loadSum('invoices', 'remaining_amount');
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        return $this->createdResponse(
            $this->transformCustomerSummary($customer, $currency),
            "Customer {$customer->customer_code} created successfully."
        );
    }

    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $tz = config('app.timezone', 'Asia/Colombo');
        $customer->load(['user', 'worksites.district', 'worksites.town', 'worksites.contacts'])
            ->loadCount(['worksites', 'complaints', 'invoices'])
            ->loadSum('invoices', 'remaining_amount');

        $stats = $this->customerService->getCustomerStatistics($customer);
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        $outstandingQuery = $this->invoiceService->filterCustomerInvoicesQuery($customer, []);
        $outstandingSummary = $this->invoiceService->summarizeInvoices($outstandingQuery, $customer, []);

        $recentComplaints = $customer->complaints()
            ->with(['worksite:id,site_name', 'category:id,name', 'priority:id,name'])
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($complaint) => [
                'id' => $complaint->id,
                'complaint_number' => $complaint->complaint_number,
                'title' => $complaint->title,
                'status' => $complaint->current_status?->value,
                'status_label' => $complaint->current_status?->label(),
                'worksite_name' => $complaint->worksite?->site_name,
                'category_name' => $complaint->category?->name,
                'priority_name' => $complaint->priority?->name,
                'created_at' => $complaint->created_at?->copy()->timezone($tz)->toIso8601String(),
            ])
            ->values();

        $worksiteIds = $customer->worksites->pluck('id');
        $maintenanceHistory = $worksiteIds->isEmpty()
            ? collect()
            : ServiceVisit::query()
                ->with(['worksite:id,site_name', 'technician.user:id,name', 'report:id,service_visit_id,report_number', 'complaint:id,complaint_number'])
                ->whereIn('worksite_id', $worksiteIds)
                ->latest('scheduled_start_at')
                ->limit(15)
                ->get()
                ->map(fn (ServiceVisit $visit) => [
                    'id' => $visit->id,
                    'visit_number' => $visit->visit_number,
                    'status' => $visit->status?->value,
                    'status_label' => $visit->status?->label(),
                    'worksite_name' => $visit->worksite?->site_name,
                    'technician_name' => $visit->technician?->user?->name,
                    'complaint_number' => $visit->complaint?->complaint_number,
                    'report_number' => $visit->report?->report_number,
                    'scheduled_start_at' => $visit->scheduled_start_at?->copy()->timezone($tz)->toIso8601String(),
                ])
                ->values();

        $worksites = $customer->worksites->map(fn ($site) => [
            'id' => $site->id,
            'site_code' => $site->site_code,
            'site_name' => $site->site_name,
            'district' => $site->district?->name,
            'town' => $site->town?->name,
            'address_line_1' => $site->address_line_1,
            'contact_number' => $site->contact_number,
            'contacts_count' => $site->contacts->count(),
        ])->values();

        return $this->successResponse([
            'customer' => $this->transformCustomerSummary($customer, $currency),
            'currency' => $currency,
            'stats' => $stats,
            'outstanding_summary' => $outstandingSummary,
            'worksites' => $worksites,
            'recent_complaints' => $recentComplaints,
            'maintenance_history' => $maintenanceHistory,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $this->authorize('update', $customer);

        $updated = $this->customerService->updateCustomer($customer, $request->validated());
        $updated->loadCount(['worksites', 'complaints', 'invoices'])
            ->loadSum('invoices', 'remaining_amount');
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        return $this->successResponse(
            $this->transformCustomerSummary($updated, $currency),
            'Customer profile updated successfully.'
        );
    }

    public function activate(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('toggleActivation', $customer->user);
        $this->userManagementService->activate($customer->user, $request->user());

        $fresh = $customer->fresh(['user'])
            ->loadCount(['worksites', 'complaints', 'invoices'])
            ->loadSum('invoices', 'remaining_amount');
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        return $this->successResponse(
            $this->transformCustomerSummary($fresh, $currency),
            "Customer {$customer->customer_code} activated."
        );
    }

    public function deactivate(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('toggleActivation', $customer->user);
        $this->userManagementService->deactivate($customer->user, $request->user(), $request->input('reason'));

        $fresh = $customer->fresh(['user'])
            ->loadCount(['worksites', 'complaints', 'invoices'])
            ->loadSum('invoices', 'remaining_amount');
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        return $this->successResponse(
            $this->transformCustomerSummary($fresh, $currency),
            "Customer {$customer->customer_code} deactivated."
        );
    }

    public function outstanding(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $customer->loadMissing('user')
            ->loadCount(['worksites', 'complaints', 'invoices'])
            ->loadSum('invoices', 'remaining_amount');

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
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        $invoices = $query
            ->with(['serviceReport:id,report_number', 'directBillingDocument:id,title', 'complaint:id,complaint_number'])
            ->withCount('payments')
            ->get()
            ->map(fn (CustomerInvoice $invoice) => $this->transformInvoice($invoice))
            ->values();

        return $this->successResponse([
            'customer' => $this->transformCustomerSummary($customer, $currency),
            'currency' => $currency,
            'summary' => $summary,
            'existing_outstanding' => $this->transformExistingOutstanding($existingOutstanding),
            'overall_remaining_amount' => $overallRemaining,
            'last_payment' => $this->transformLastPayment($lastPayment),
            'invoices' => $invoices,
        ]);
    }

    public function recordExistingOutstandingPayment(
        RecordCustomerInvoicePaymentRequest $request,
        Customer $customer
    ): JsonResponse {
        $this->authorize('view', $customer);

        $validated = $request->validated();
        $amount = (float) $validated['amount'];
        $currency = $this->companyDetailService->current()->currency_symbol ?: 'LKR';

        try {
            $updated = $this->invoiceService->recordExistingOutstandingPayment(
                $customer,
                $amount,
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (DomainException $e) {
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }

        return $this->successResponse(
            $this->transformExistingOutstanding($this->invoiceService->formatExistingOutstanding($updated)),
            "Payment of {$currency} ".number_format($amount, 2).' recorded for Existing Outstanding.'
        );
    }

    public function settleOutstanding(
        RecordCustomerInvoicePaymentRequest $request,
        Customer $customer
    ): JsonResponse {
        $this->authorize('view', $customer);

        $tz = config('app.timezone', 'Asia/Colombo');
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
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }

        $lastPayment = $this->invoiceService->getLatestPaymentSummary($customer);
        $details = collect($result['allocations'])
            ->map(fn (array $a): string => "{$a['invoice_number']} ({$a['payment_status_label']})")
            ->implode(', ');

        return $this->successResponse([
            'settlement_batch_id' => $result['settlement_batch_id'],
            'paid_at' => $result['paid_at']->copy()->timezone($tz)->toIso8601String(),
            'total_allocated' => $result['total_allocated'],
            'settled_count' => $result['settled_count'],
            'remaining_outstanding' => $result['remaining_outstanding'],
            'allocations' => $result['allocations'],
            'last_payment' => $this->transformLastPayment($lastPayment),
        ], "Auto-settled {$currency} ".number_format($result['total_allocated'], 2)." across {$result['settled_count']} invoice(s): {$details}.");
    }

    public function recordPayment(
        RecordCustomerInvoicePaymentRequest $request,
        Customer $customer,
        CustomerInvoice $invoice
    ): JsonResponse {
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
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }

        $updated->load(['serviceReport:id,report_number', 'directBillingDocument:id,title', 'complaint:id,complaint_number'])
            ->loadCount('payments');

        return $this->successResponse(
            $this->transformInvoice($updated),
            "Payment of {$currency} ".number_format($amount, 2)." recorded for {$updated->invoice_number}."
        );
    }

    private function transformCustomerSummary(Customer $customer, string $currency): array
    {
        $user = $customer->user;

        return [
            'id' => $customer->id,
            'customer_code' => $customer->customer_code,
            'customer_type' => $customer->customer_type?->value,
            'customer_type_label' => $customer->customer_type?->label(),
            'company_name' => $customer->company_name,
            'billing_address' => $customer->billing_address,
            'notes' => $customer->notes,
            'is_active' => (bool) ($user?->is_active ?? false),
            'worksites_count' => (int) ($customer->worksites_count ?? 0),
            'complaints_count' => (int) ($customer->complaints_count ?? 0),
            'invoices_count' => (int) ($customer->invoices_count ?? 0),
            'existing_outstanding_amount' => round((float) ($customer->existing_outstanding_amount ?? 0), 2),
            'existing_outstanding_paid' => round((float) ($customer->existing_outstanding_paid ?? 0), 2),
            'existing_outstanding_remaining' => round((float) ($customer->existing_outstanding_remaining ?? 0), 2),
            'outstanding_amount' => round((float) ($customer->invoices_sum_remaining_amount ?? 0) + (float) ($customer->existing_outstanding_remaining ?? 0), 2),
            'currency' => $currency,
            'user' => [
                'id' => $user?->id,
                'name' => $user?->name,
                'email' => $user?->email,
                'phone' => $user?->phone,
                'is_active' => (bool) ($user?->is_active ?? false),
            ],
        ];
    }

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

    private function transformInvoice(CustomerInvoice $invoice): array
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return [
            'id' => $invoice->id,
            'service_report_id' => $invoice->service_report_id,
            'direct_billing_document_id' => $invoice->direct_billing_document_id,
            'is_direct' => $invoice->direct_billing_document_id !== null,
            'service_visit_id' => $invoice->service_visit_id,
            'complaint_id' => $invoice->complaint_id,
            'report_number' => $invoice->serviceReport?->report_number,
            'complaint_number' => $invoice->complaint?->complaint_number,
            'invoice_number' => $invoice->invoice_number,
            'issued_at' => $invoice->issued_at?->copy()->timezone($tz)->toIso8601String(),
            'age_days' => $invoice->ageDays(),
            'age_label' => $invoice->ageLabel(),
            'invoice_amount' => round((float) $invoice->invoice_amount, 2),
            'paid_amount' => round((float) $invoice->paid_amount, 2),
            'remaining_amount' => round((float) $invoice->remaining_amount, 2),
            'payment_status' => $invoice->payment_status,
            'payment_status_label' => $invoice->paymentStatusLabel(),
            'last_paid_at' => $invoice->last_paid_at?->copy()->timezone($tz)->toIso8601String(),
            'payments_count' => (int) ($invoice->payments_count ?? 0),
            'pdf_url' => $invoice->direct_billing_document_id
                ? route('api.v1.technician.direct-billing.pdf', ['document' => $invoice->direct_billing_document_id, 'type' => 'invoice'])
                : ($invoice->service_report_id
                    ? route('api.v1.reports.billing-document.pdf', ['report' => $invoice->service_report_id, 'type' => 'invoice'])
                    : null),
        ];
    }
}
