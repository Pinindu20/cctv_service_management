<?php

namespace App\Http\Controllers\Web\Technician;

use App\Enums\AppointmentProposalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\StoreAppointmentProposalRequest;
use App\Models\Complaint;
use App\Models\ComplaintAppointmentProposal;
use App\Models\ServiceVisit;
use App\Services\AppointmentSchedulingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentSchedulingService $schedulingService,
    ) {}

    public function index(Request $request): View
    {
        $technician = $request->user()->technicianProfile;
        abort_unless($technician !== null, 403);

        $visits = ServiceVisit::query()
            ->with(['complaint.customer.user', 'worksite.district', 'worksite.town'])
            ->where('technician_id', $technician->id)
            ->orderBy('scheduled_start_at')
            ->paginate(12, ['*'], 'visits_page')
            ->withQueryString();

        $pendingProposals = ComplaintAppointmentProposal::query()
            ->with(['complaint.customer.user', 'complaint.worksite'])
            ->where('technician_id', $technician->id)
            ->where('status', AppointmentProposalStatus::PendingCustomerApproval->value)
            ->orderBy('proposed_start_at')
            ->get();

        return view('technician.appointments.index', compact('technician', 'visits', 'pendingProposals'));
    }

    public function propose(StoreAppointmentProposalRequest $request, Complaint $complaint): RedirectResponse
    {
        $technician = $request->user()->technicianProfile;

        $proposal = $this->schedulingService->proposeByTechnician(
            $complaint,
            $technician,
            $request->user(),
            $request->validated()
        );

        return back()->with('success', "Appointment proposal (Attempt #{$proposal->attempt_number}) sent to customer for approval.");
    }
}
