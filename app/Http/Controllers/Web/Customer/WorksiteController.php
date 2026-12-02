<?php

namespace App\Http\Controllers\Web\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreWorksiteRequest;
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

        $worksites = $request->user()
            ->customerProfile
            ->worksites()
            ->with(['district', 'town'])
            ->withCount('contacts')
            ->latest()
            ->paginate(10);

        return view('customer.worksites.index', compact('worksites'));
    }

    public function show(CustomerWorksite $worksite): View
    {
        $this->authorize('view', $worksite);

        $worksite->load(['district', 'town', 'contacts']);

        return view('customer.worksites.show', compact('worksite'));
    }

    public function create(): View
    {
        $this->authorize('create', CustomerWorksite::class);

        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);

        return view('customer.worksites.create', compact('districts', 'towns'));
    }

    public function store(StoreWorksiteRequest $request): RedirectResponse
    {
        $this->authorize('create', CustomerWorksite::class);

        $worksite = $this->worksiteService->createForCustomer(
            $request->user()->customerProfile,
            $request->validated()
        );

        return redirect()->route('customer.worksites.show', $worksite)
            ->with('success', 'Worksite added successfully. You can now add site contact persons below.');
    }

    public function edit(CustomerWorksite $worksite): View
    {
        $this->authorize('update', $worksite);

        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);

        return view('customer.worksites.edit', compact('worksite', 'districts', 'towns'));
    }

    public function update(StoreWorksiteRequest $request, CustomerWorksite $worksite): RedirectResponse
    {
        $this->authorize('update', $worksite);

        $this->worksiteService->update($worksite, $request->validated());

        return redirect()->route('customer.worksites.show', $worksite)
            ->with('success', 'Worksite updated successfully.');
    }

    public function destroy(CustomerWorksite $worksite): RedirectResponse
    {
        $this->authorize('delete', $worksite);

        $this->worksiteService->delete($worksite);

        return redirect()->route('customer.worksites.index')
            ->with('success', 'Worksite removed.');
    }
}
