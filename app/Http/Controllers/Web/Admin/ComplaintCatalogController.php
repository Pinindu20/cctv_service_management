<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreComplaintCategoryRequest;
use App\Http\Requests\Admin\StoreComplaintServiceTypeRequest;
use App\Models\ComplaintCategory;
use App\Models\ComplaintServiceType;
use App\Services\ComplaintCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ComplaintCatalogController extends Controller
{
    public function __construct(
        private readonly ComplaintCatalogService $catalogService,
    ) {}

    public function index(): View
    {
        $categories = ComplaintCategory::query()
            ->with(['serviceTypes' => fn ($q) => $q->withCount('complaints')->orderBy('name')])
            ->withCount('complaints')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $nextSortOrder = $this->catalogService->nextCategorySortOrder();

        return view('admin.categories.index', compact('categories', 'nextSortOrder'));
    }

    public function storeCategory(StoreComplaintCategoryRequest $request): RedirectResponse
    {
        $this->catalogService->createCategory($request->validated());

        return back()->with('success', 'Complaint category added.');
    }

    public function updateCategory(StoreComplaintCategoryRequest $request, ComplaintCategory $category): RedirectResponse
    {
        $this->catalogService->updateCategory($category, $request->validated());

        return back()->with('success', 'Complaint category updated.');
    }

    public function toggleCategory(ComplaintCategory $category): RedirectResponse
    {
        $updated = $this->catalogService->toggleCategory($category);

        return back()->with('success', 'Category marked as '.($updated->is_active ? 'active' : 'inactive').'.');
    }

    public function destroyCategory(ComplaintCategory $category): RedirectResponse
    {
        $this->catalogService->deleteCategory($category);

        return back()->with('success', 'Complaint category deleted.');
    }

    public function storeServiceType(StoreComplaintServiceTypeRequest $request): RedirectResponse
    {
        $this->catalogService->createServiceType($request->validated());

        return back()->with('success', 'Service type added.');
    }

    public function updateServiceType(StoreComplaintServiceTypeRequest $request, ComplaintServiceType $serviceType): RedirectResponse
    {
        $this->catalogService->updateServiceType($serviceType, $request->validated());

        return back()->with('success', 'Service type updated.');
    }

    public function toggleServiceType(ComplaintServiceType $serviceType): RedirectResponse
    {
        $updated = $this->catalogService->toggleServiceType($serviceType);

        return back()->with('success', 'Service type marked as '.($updated->is_active ? 'active' : 'inactive').'.');
    }

    public function destroyServiceType(ComplaintServiceType $serviceType): RedirectResponse
    {
        $this->catalogService->deleteServiceType($serviceType);

        return back()->with('success', 'Service type deleted.');
    }
}
