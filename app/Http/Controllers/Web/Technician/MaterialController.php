<?php

namespace App\Http\Controllers\Web\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMaterialRequest;
use App\Models\Material;
use App\Services\MaterialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaterialController extends Controller
{
    public function __construct(
        private readonly MaterialService $materialService,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('search')->toString();
        $statusFilter = $request->string('status')->toString();

        $materials = $this->materialService->listAll($search, $statusFilter);
        $routePrefix = 'technician';

        return view('admin.materials.index', compact('materials', 'search', 'statusFilter', 'routePrefix'));
    }

    public function store(StoreMaterialRequest $request): RedirectResponse
    {
        $material = $this->materialService->create($request->validated(), $request->user());

        return back()->with('success', "Material '{$material->name}' added to catalog.");
    }

    public function update(StoreMaterialRequest $request, Material $material): RedirectResponse
    {
        $updated = $this->materialService->update($material, $request->validated());

        return back()->with('success', "Material '{$updated->name}' updated.");
    }

    public function toggleActive(Material $material): RedirectResponse
    {
        $updated = $this->materialService->toggleActive($material);
        $label = $updated->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Material '{$updated->name}' {$label}.");
    }

    public function destroy(Material $material): RedirectResponse
    {
        try {
            $name = $material->name;
            $this->materialService->delete($material);

            return back()->with('success', "Material '{$name}' deleted.");
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
