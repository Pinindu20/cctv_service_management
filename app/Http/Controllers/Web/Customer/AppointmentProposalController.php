<?php

namespace App\Http\Controllers\Web\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\RejectAppointmentProposalRequest;
use App\Models\ComplaintAppointmentProposal;
use App\Services\AppointmentSchedulingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AppointmentProposalController extends Controller
{
    public function __construct(
        private readonly AppointmentSchedulingService $schedulingService,
    ) {}

    public function accept(Request $request, ComplaintAppointmentProposal $proposal): RedirectResponse
    {
        Gate::authorize('accept', $proposal);

        $visit = $this->schedulingService->acceptProposal($proposal, $request->user());

        return back()->with('success', "Appointment confirmed ({$visit->visit_number}). Technician notified.");
    }

    public function reject(RejectAppointmentProposalRequest $request, ComplaintAppointmentProposal $proposal): RedirectResponse
    {
        $updated = $this->schedulingService->rejectProposal(
            $proposal,
            $request->user(),
            $request->validated()['reason']
        );

        $maxAttempts = (int) config('service_management.scheduling.max_appointment_proposals', 3);

        $message = $updated->attempt_number >= $maxAttempts
            ? '3rd appointment attempt declined. Complaint moved to Admin Review Required for scheduling intervention.'
            : 'Reschedule requested. Technician has been notified to propose another date and time.';

        return back()->with('success', $message);
    }
}
