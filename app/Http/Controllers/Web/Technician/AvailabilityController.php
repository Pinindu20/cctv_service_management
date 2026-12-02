<?php

namespace App\Http\Controllers\Web\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Technician\SaveWeeklyAvailabilityRequest;
use App\Http\Requests\Technician\StoreSpecialAvailabilityRequest;
use App\Http\Requests\Technician\StoreTechnicianLeaveRequest;
use App\Models\TechnicianLeave;
use App\Models\TechnicianSpecialAvailability;
use App\Services\TechnicianAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AvailabilityController extends Controller
{
    public function __construct(
        private readonly TechnicianAvailabilityService $availabilityService,
    ) {}

    public function index(Request $request): View
    {
        $technician = $request->user()->technicianProfile;
        $technician->load([
            'availabilities',
            'leaves' => fn ($q) => $q->latest(),
            'specialAvailabilities' => fn ($q) => $q->orderBy('date'),
        ]);

        $weeklyMap = $technician->availabilities->keyBy('day_of_week');

        return view('technician.availability.index', compact('technician', 'weeklyMap'));
    }

    public function saveWeekly(SaveWeeklyAvailabilityRequest $request): RedirectResponse
    {
        $technician = $request->user()->technicianProfile;
        $this->authorize('manageAvailability', $technician);

        try {
            $this->availabilityService->saveWeeklySchedule($technician, $request->validated('days'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Weekly availability schedule saved.');
    }

    public function storeLeave(StoreTechnicianLeaveRequest $request): RedirectResponse
    {
        $technician = $request->user()->technicianProfile;
        $this->authorize('manageAvailability', $technician);

        try {
            $this->availabilityService->requestLeave($technician, $request->validated());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Leave request submitted.');
    }

    public function cancelLeave(Request $request, TechnicianLeave $leave): RedirectResponse
    {
        $technician = $request->user()->technicianProfile;
        abort_unless($leave->technician_id === $technician->id, 403);

        $this->availabilityService->cancelLeave($leave);

        return back()->with('success', 'Leave request cancelled.');
    }

    public function storeSpecial(StoreSpecialAvailabilityRequest $request): RedirectResponse
    {
        $technician = $request->user()->technicianProfile;
        $this->authorize('manageAvailability', $technician);

        try {
            $this->availabilityService->saveSpecialAvailability($technician, $request->validated());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Special availability saved.');
    }

    public function destroySpecial(Request $request, TechnicianSpecialAvailability $special): RedirectResponse
    {
        $technician = $request->user()->technicianProfile;
        abort_unless($special->technician_id === $technician->id, 403);

        $this->availabilityService->deleteSpecialAvailability($special);

        return back()->with('success', 'Special availability removed.');
    }
}
