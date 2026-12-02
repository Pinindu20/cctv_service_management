<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectTechnicianRequest;
use App\Models\Technician;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $roleFilter = $request->string('role')->toString();
        $statusFilter = $request->string('status')->toString();
        $approvalFilter = $request->string('approval')->toString();
        $search = trim($request->string('search')->toString());

        $users = User::query()
            ->with(['primaryRole', 'customerProfile', 'technicianProfile.position', 'technicianProfile.district'])
            ->when($roleFilter !== '', fn ($q) => $q->whereHas('primaryRole', fn ($r) => $r->where('name', $roleFilter)))
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($approvalFilter !== '', fn ($q) => $q->whereHas('technicianProfile', fn ($t) => $t->where('approval_status', $approvalFilter)))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'roleFilter', 'statusFilter', 'approvalFilter', 'search'));
    }

    public function activate(Request $request, User $user): RedirectResponse
    {
        $this->authorize('toggleActivation', $user);

        $this->userManagementService->activate($user, $request->user());

        return back()->with('success', "Account for {$user->name} has been activated.");
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->authorize('toggleActivation', $user);

        $this->userManagementService->deactivate(
            $user,
            $request->user(),
            $request->input('reason')
        );

        return back()->with('success', "Account for {$user->name} has been deactivated and active sessions revoked.");
    }

    public function approveTechnician(Request $request, Technician $technician): RedirectResponse
    {
        $this->authorize('approve', $technician);

        $this->userManagementService->approveTechnician($technician, $request->user());

        return back()->with('success', "Technician {$technician->user->name} has been approved.");
    }

    public function rejectTechnician(RejectTechnicianRequest $request, Technician $technician): RedirectResponse
    {
        $this->authorize('reject', $technician);

        $this->userManagementService->rejectTechnician(
            $technician,
            $request->user(),
            $request->string('reason')->toString()
        );

        return back()->with('success', "Technician {$technician->user->name} registration has been rejected.");
    }
}
