<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreWorksiteRequest;
use App\Models\Customer;
use App\Models\CustomerWorksite;
use App\Models\District;
use App\Models\Town;
use App\Services\CustomerWorksiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorksiteController extends Controller
{
    public function __construct(
        private readonly CustomerWorksiteService $worksiteService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', CustomerWorksite::class);

        $search = trim($request->string('search')->toString());
        $customerId = $request->string('customer_id')->toString();
        $districtId = $request->string('district_id')->toString();

        $worksites = CustomerWorksite::query()
            ->with(['customer.user', 'district', 'town'])
            ->withCount('contacts')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('site_code', 'like', "%{$search}%")
                        ->orWhere('site_name', 'like', "%{$search}%")
                        ->orWhere('address_line_1', 'like', "%{$search}%")
                        ->orWhere('contact_number', 'like', "%{$search}%");
                });
            })
            ->when($customerId !== '', fn ($q) => $q->where('customer_id', $customerId))
            ->when($districtId !== '', fn ($q) => $q->where('district_id', $districtId))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $customers = Customer::query()->with('user:id,name')->orderBy('customer_code')->get();
        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);

        return view('admin.worksites.index', compact('worksites', 'customers', 'districts', 'search', 'customerId', 'districtId'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', CustomerWorksite::class);

        $customers = Customer::query()->with('user:id,name')->orderBy('customer_code')->get();
        $selectedCustomerId = $request->query('customer_id');
        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);

        return view('admin.worksites.create', compact('customers', 'selectedCustomerId', 'districts', 'towns'));
    }

    public function store(StoreWorksiteRequest $request): RedirectResponse
    {
        $this->authorize('create', CustomerWorksite::class);

        $customerId = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
        ])['customer_id'];

        $customer = Customer::query()->findOrFail($customerId);
        $worksite = $this->worksiteService->createForCustomer($customer, $request->validated());

        return redirect()->route('admin.worksites.show', $worksite)
            ->with('success', "Worksite {$worksite->site_code} created for {$customer->customer_code}.");
    }

    public function show(CustomerWorksite $worksite): View
    {
        $this->authorize('view', $worksite);

        $worksite->load(['customer.user', 'district', 'town', 'contacts', 'assets', 'complaints.category', 'serviceVisits.technician.user']);

        return view('admin.worksites.show', compact('worksite'));
    }

    public function edit(CustomerWorksite $worksite): View
    {
        $this->authorize('update', $worksite);

        $worksite->load(['customer.user']);
        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);

        return view('admin.worksites.edit', compact('worksite', 'districts', 'towns'));
    }

    public function update(StoreWorksiteRequest $request, CustomerWorksite $worksite): RedirectResponse
    {
        $this->authorize('update', $worksite);

        $this->worksiteService->update($worksite, $request->validated());

        return redirect()->route('admin.worksites.show', $worksite)
            ->with('success', 'Worksite updated successfully.');
    }

    public function destroy(CustomerWorksite $worksite): RedirectResponse
    {
        $this->authorize('delete', $worksite);

        $customer = $worksite->customer;
        $this->worksiteService->delete($worksite);

        return redirect()->route('admin.customers.show', $customer)
            ->with('success', 'Worksite removed.');
    }
}
