<?php

namespace App\Http\Controllers\Web\Technician;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\District;
use App\Models\ServiceVisit;
use App\Services\AdminCustomerService;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(
        private readonly AdminCustomerService $customerService,
        private readonly UserManagementService $userManagementService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Customer::class);

        $search = trim($request->string('search')->toString());
        $type = $request->string('customer_type')->toString();
        $status = $request->string('status')->toString();
        $districtId = $request->string('district_id')->toString();

        $customers = Customer::query()
            ->with(['user'])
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
            ->when($type !== '', fn ($q) => $q->where('customer_type', $type))
            ->when($status === 'active', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', true)))
            ->when($status === 'inactive', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', false)))
            ->when($districtId !== '', fn ($q) => $q->whereHas('worksites', fn ($w) => $w->where('district_id', $districtId)))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $routePrefix = 'technician';

        return view('admin.customers.index', compact(
            'customers',
            'districts',
            'search',
            'type',
            'status',
            'districtId',
            'routePrefix',
        ));
    }

    public function create(): View
    {
        $this->authorize('create', Customer::class);
        $routePrefix = 'technician';

        return view('admin.customers.create', compact('routePrefix'));
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $this->authorize('create', Customer::class);

        $customer = $this->customerService->createCustomer($request->validated());

        return redirect()->route('technician.customers.show', $customer)
            ->with('success', "Customer {$customer->customer_code} created successfully.");
    }

    public function show(Customer $customer): View
    {
        $this->authorize('view', $customer);

        $customer->load(['user', 'worksites.district', 'worksites.town', 'worksites.contacts']);

        $stats = $this->customerService->getCustomerStatistics($customer);

        $complaints = $customer->complaints()
            ->with(['worksite', 'category', 'priority'])
            ->latest()
            ->paginate(10, ['*'], 'complaints_page');

        $worksiteIds = $customer->worksites->pluck('id');
        $maintenanceHistory = $worksiteIds->isEmpty()
            ? collect()
            : ServiceVisit::query()
                ->with(['worksite', 'technician.user', 'report', 'complaint'])
                ->whereIn('worksite_id', $worksiteIds)
                ->latest('scheduled_start_at')
                ->limit(15)
                ->get();

        $routePrefix = 'technician';

        return view('admin.customers.show', compact(
            'customer',
            'stats',
            'complaints',
            'maintenanceHistory',
            'routePrefix',
        ));
    }

    public function edit(Customer $customer): View
    {
        $this->authorize('update', $customer);
        $customer->load('user');
        $routePrefix = 'technician';

        return view('admin.customers.edit', compact('customer', 'routePrefix'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);

        $this->customerService->updateCustomer($customer, $request->validated());

        return redirect()->route('technician.customers.show', $customer)
            ->with('success', 'Customer profile updated successfully.');
    }

    public function activate(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorize('toggleActivation', $customer->user);
        $this->userManagementService->activate($customer->user, $request->user());

        return back()->with('success', "Customer {$customer->customer_code} activated.");
    }

    public function deactivate(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorize('toggleActivation', $customer->user);
        $this->userManagementService->deactivate($customer->user, $request->user(), $request->input('reason'));

        return back()->with('success', "Customer {$customer->customer_code} deactivated and active sessions revoked.");
    }
}
