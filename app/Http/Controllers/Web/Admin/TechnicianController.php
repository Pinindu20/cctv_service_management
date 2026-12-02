<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\TechnicianDutyStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectTechnicianRequest;
use App\Http\Requests\Admin\StoreTechnicianRequest;
use App\Http\Requests\Admin\StoreTechnicianServiceAreaRequest;
use App\Http\Requests\Admin\UpdateTechnicianRequest;
use App\Http\Resources\V1\TechnicianResource;
use App\Models\District;
use App\Models\Technician;
use App\Models\TechnicianLeave;
use App\Models\TechnicianPosition;
use App\Models\TechnicianServiceArea;
use App\Models\Town;
use App\Services\AdminTechnicianService;
use App\Services\TechnicianAvailabilityService;
use App\Services\TechnicianServiceAreaService;
use App\Services\UserManagementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TechnicianController extends Controller
{
    public function __construct(
        private readonly AdminTechnicianService $technicianService,
        private readonly UserManagementService $userManagementService,
        private readonly TechnicianServiceAreaService $serviceAreaService,
        private readonly TechnicianAvailabilityService $availabilityService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Technician::class);

        $search = trim($request->string('search')->toString());
        $approval = $request->string('approval_status')->toString();
        $positionId = $request->string('position_id')->toString();
        $districtId = $request->string('district_id')->toString();
        $dutyStatus = $request->string('duty_status')->toString();
        $accountStatus = $request->string('account_status')->toString();

        $technicians = Technician::query()
            ->with(['user', 'position', 'district', 'town', 'activeLocationSession'])
            ->withCount(['serviceAreas', 'serviceReports'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('employee_code', 'like', "%{$search}%")
                        ->orWhere('nic', 'like', "%{$search}%")
                        ->orWhere('registration_number', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($u) use ($search): void {
                            $u->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            })
            ->when($approval !== '', fn ($q) => $q->where('approval_status', $approval))
            ->when($positionId !== '', fn ($q) => $q->where('position_id', $positionId))
            ->when($districtId !== '', function ($q) use ($districtId): void {
                $q->where(function ($sub) use ($districtId): void {
                    $sub->where('district_id', $districtId)
                        ->orWhereHas('serviceAreas', fn ($a) => $a->where('district_id', $districtId));
                });
            })
            ->when($dutyStatus !== '', fn ($q) => $q->where('duty_status', $dutyStatus))
            ->when($accountStatus === 'active', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', true)))
            ->when($accountStatus === 'suspended', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', false)))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $positions = TechnicianPosition::query()->orderBy('level')->orderBy('name')->get(['id', 'name']);
        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $dutyStatuses = TechnicianDutyStatus::cases();
        $approvalStatuses = TechnicianApprovalStatus::cases();

        return view('admin.technicians.index', compact(
            'technicians',
            'positions',
            'districts',
            'dutyStatuses',
            'approvalStatuses',
            'search',
            'approval',
            'positionId',
            'districtId',
            'dutyStatus',
            'accountStatus'
        ));
    }

    public function create(): View
    {
        $this->authorize('create', Technician::class);

        $positions = TechnicianPosition::query()->active()->orderBy('level')->orderBy('name')->get(['id', 'name']);
        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);

        return view('admin.technicians.create', compact('positions', 'districts', 'towns'));
    }

    public function store(StoreTechnicianRequest $request): RedirectResponse
    {
        $this->authorize('create', Technician::class);

        $technician = $this->technicianService->createTechnician(
            $request->validated(),
            $request->file('avatar'),
            $request->user()
        );

        return redirect()->route('admin.technicians.show', $technician)
            ->with('success', "Technician {$technician->employee_code} created successfully.");
    }

    public function show(Technician $technician): View
    {
        $this->authorize('view', $technician);

        $technician->load([
            'user',
            'position',
            'district',
            'town',
            'approvedBy:id,name',
            'serviceAreas.district',
            'serviceAreas.town',
            'availabilities',
            'leaves' => fn ($q) => $q->latest()->limit(10),
            'specialAvailabilities' => fn ($q) => $q->orderBy('date'),
            'activeLocationSession',
        ]);

        $stats = $this->technicianService->getPerformanceStatistics($technician);

        $assignedComplaints = $technician->complaintAssignments()
            ->with(['complaint.customer.user', 'complaint.worksite', 'complaint.category', 'complaint.priority'])
            ->latest('assigned_at')
            ->limit(10)
            ->get();

        $completedJobs = $technician->serviceVisits()
            ->with(['worksite.customer.user', 'complaint', 'report'])
            ->where('status', ServiceVisitStatus::Completed->value)
            ->latest('completed_at')
            ->limit(10)
            ->get();

        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);

        return view('admin.technicians.show', compact(
            'technician',
            'stats',
            'assignedComplaints',
            'completedJobs',
            'districts',
            'towns'
        ));
    }

    public function edit(Technician $technician): View
    {
        $this->authorize('update', $technician);

        $technician->load('user');
        $positions = TechnicianPosition::query()->orderBy('level')->orderBy('name')->get(['id', 'name', 'is_active']);
        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);

        return view('admin.technicians.edit', compact('technician', 'positions', 'districts', 'towns'));
    }

    public function update(UpdateTechnicianRequest $request, Technician $technician): RedirectResponse
    {
        $this->authorize('update', $technician);

        $this->technicianService->updateTechnician(
            $technician,
            $request->validated(),
            $request->file('avatar')
        );

        return redirect()->route('admin.technicians.show', $technician)
            ->with('success', 'Technician profile updated successfully.');
    }

    public function approve(Request $request, Technician $technician): RedirectResponse
    {
        $this->authorize('approve', $technician);

        $this->userManagementService->approveTechnician($technician, $request->user());

        return back()->with('success', "Technician {$technician->user->name} approved.");
    }

    public function reject(RejectTechnicianRequest $request, Technician $technician): RedirectResponse
    {
        $this->authorize('reject', $technician);

        $this->userManagementService->rejectTechnician(
            $technician,
            $request->user(),
            $request->string('reason')->toString()
        );

        return back()->with('success', "Technician {$technician->user->name} rejected.");
    }

    public function suspend(Request $request, Technician $technician): RedirectResponse
    {
        $this->authorize('suspend', $technician);

        $this->technicianService->suspendTechnician(
            $technician,
            $request->user(),
            $request->input('reason')
        );

        return back()->with('success', "Technician {$technician->user->name} suspended and active sessions revoked.");
    }

    public function reactivate(Request $request, Technician $technician): RedirectResponse
    {
        $this->authorize('reactivate', $technician);

        $this->technicianService->reactivateTechnician($technician, $request->user());

        return back()->with('success', "Technician {$technician->user->name} reactivated.");
    }

    public function addServiceArea(StoreTechnicianServiceAreaRequest $request, Technician $technician): RedirectResponse
    {
        $this->authorize('manageServiceAreas', $technician);

        $data = $request->validated();
        $this->serviceAreaService->addServiceArea(
            $technician,
            (int) $data['district_id'],
            isset($data['town_id']) && $data['town_id'] !== '' ? (int) $data['town_id'] : null,
            (bool) ($data['is_primary_area'] ?? false)
        );

        return back()->with('success', 'Service area added to technician.');
    }

    public function removeServiceArea(Technician $technician, TechnicianServiceArea $area): RedirectResponse
    {
        $this->authorize('manageServiceAreas', $technician);
        abort_unless($area->technician_id === $technician->id, 404);

        $this->serviceAreaService->removeServiceArea($area);

        return back()->with('success', 'Service area removed.');
    }

    public function approveLeave(Request $request, TechnicianLeave $leave): RedirectResponse
    {
        $this->authorize('manageAvailability', $leave->technician);
        $this->availabilityService->approveLeave($leave, $request->user());

        return back()->with('success', 'Technician leave approved.');
    }

    public function rejectLeave(Request $request, TechnicianLeave $leave): RedirectResponse
    {
        $this->authorize('manageAvailability', $leave->technician);
        $this->availabilityService->rejectLeave($leave, $request->user());

        return back()->with('success', 'Technician leave rejected.');
    }

    public function suggestions(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Technician::class);

        $validated = $request->validate([
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'town_id' => ['nullable', 'integer', 'exists:towns,id'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date', 'after:start_at'],
        ]);

        try {
            $startAt = isset($validated['start_at']) ? Carbon::parse($validated['start_at']) : null;
            $endAt = isset($validated['end_at']) ? Carbon::parse($validated['end_at']) : null;

            $suggestions = $this->serviceAreaService->suggestTechniciansForLocation(
                (int) $validated['district_id'],
                isset($validated['town_id']) ? (int) $validated['town_id'] : null,
                $startAt,
                $endAt
            );

            return response()->json([
                'success' => true,
                'data' => $suggestions->map(fn (array $item) => [
                    'technician' => new TechnicianResource($item['technician']),
                    'score' => $item['score'],
                    'match_reasons' => $item['match_reasons'],
                    'available_for_slot' => $item['available_for_slot'],
                    'unavailability_reason' => $item['unavailability_reason'],
                ])->values(),
            ]);
        } catch (DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error_code' => $e->errorCode,
            ], $e->statusCode);
        }
    }
}
