<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTechnicianPositionRequest;
use App\Models\TechnicianPosition;
use App\Services\TechnicianPositionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TechnicianPositionController extends Controller
{
    public function __construct(
        private readonly TechnicianPositionService $positionService,
    ) {}

    public function index(): View
    {
        $positions = TechnicianPosition::query()
            ->withCount('technicians')
            ->orderBy('level')
            ->orderBy('name')
            ->get();

        return view('admin.positions.index', compact('positions'));
    }

    public function store(StoreTechnicianPositionRequest $request): RedirectResponse
    {
        $position = $this->positionService->create($request->validated());

        return back()->with('success', "Position '{$position->name}' added.");
    }

    public function update(StoreTechnicianPositionRequest $request, TechnicianPosition $position): RedirectResponse
    {
        $this->positionService->update($position, $request->validated());

        return back()->with('success', "Position '{$position->name}' updated.");
    }

    public function toggleActive(TechnicianPosition $position): RedirectResponse
    {
        $updated = $this->positionService->toggleActive($position);
        $label = $updated->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Position '{$updated->name}' {$label}.");
    }
}
