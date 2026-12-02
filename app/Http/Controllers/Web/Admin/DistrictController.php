<?php

namespace App\Http\Controllers\Web\Admin;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDistrictRequest;
use App\Http\Requests\Admin\StoreTownRequest;
use App\Models\District;
use App\Models\Town;
use App\Services\GeoLocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DistrictController extends Controller
{
    public function __construct(
        private readonly GeoLocationService $geoService,
    ) {}

    public function index(Request $request): View
    {
        $selectedDistrictId = $request->query('district_id');

        $districts = District::query()
            ->withCount(['towns', 'worksites'])
            ->orderBy('name')
            ->get();

        $towns = Town::query()
            ->with('district:id,name')
            ->withCount('worksites')
            ->when($selectedDistrictId, fn ($q) => $q->where('district_id', $selectedDistrictId))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.districts.index', compact('districts', 'towns', 'selectedDistrictId'));
    }

    public function store(StoreDistrictRequest $request): RedirectResponse
    {
        $district = $this->geoService->createDistrict($request->validated());

        return back()->with('success', "District '{$district->name}' created.");
    }

    public function update(StoreDistrictRequest $request, District $district): RedirectResponse
    {
        $this->geoService->updateDistrict($district, $request->validated());

        return back()->with('success', "District '{$district->name}' updated.");
    }

    public function destroy(District $district): RedirectResponse
    {
        try {
            $this->geoService->deleteDistrict($district);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'District deleted.');
    }

    public function storeTown(StoreTownRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $district = District::query()->findOrFail($validated['district_id']);
        $town = $this->geoService->createTown($district, $validated);

        return back()->with('success', "Town '{$town->name}' added to {$district->name}.");
    }

    public function updateTown(StoreTownRequest $request, Town $town): RedirectResponse
    {
        $this->geoService->updateTown($town, $request->validated());

        return back()->with('success', "Town '{$town->name}' updated.");
    }

    public function destroyTown(Town $town): RedirectResponse
    {
        try {
            $this->geoService->deleteTown($town);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Town deleted.');
    }
}
