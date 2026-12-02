<?php

namespace App\Http\Controllers\Web\Customer;

use App\Enums\AppointmentProposalStatus;
use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreFeedbackRequest;
use App\Models\Complaint;
use App\Models\ComplaintAppointmentProposal;
use App\Services\CustomerPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function __construct(
        private readonly CustomerPortalService $portalService,
    ) {}

    public function complaints(Request $request): View
    {
        $customer = $request->user()->customerProfile;
        $status = $request->string('status')->toString();

        $complaints = $customer->complaints()
            ->with(['worksite', 'category', 'serviceType', 'priority', 'feedback'])
            ->when($status !== '', fn ($q) => $q->where('current_status', $status))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('customer.complaints.index', compact('complaints', 'status'));
    }

    public function appointments(Request $request): View
    {
        $customer = $request->user()->customerProfile;

        $pendingProposals = ComplaintAppointmentProposal::query()
            ->with(['complaint.worksite', 'technician.user', 'technician.position'])
            ->whereHas('complaint', fn ($q) => $q->where('customer_id', $customer->id))
            ->where('status', AppointmentProposalStatus::PendingCustomerApproval->value)
            ->orderBy('proposed_start_at')
            ->get();

        $appointments = $customer->serviceVisits()
            ->with(['worksite', 'technician.user', 'complaint', 'report'])
            ->latest('scheduled_start_at')
            ->paginate(12);

        return view('customer.appointments.index', compact('appointments', 'pendingProposals'));
    }

    public function notifications(Request $request): View
    {
        $notifications = $request->user()->notifications()->latest()->paginate(15);

        return view('customer.notifications.index', compact('notifications'));
    }

    public function markNotificationRead(Request $request, string $notificationId): RedirectResponse|JsonResponse
    {
        $this->portalService->markNotificationRead($request->user(), $notificationId);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'id' => $notificationId,
                'unread_count' => $request->user()->unreadNotifications()->count(),
                'message' => 'Notification marked as read.',
            ]);
        }

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllNotificationsRead(Request $request): RedirectResponse|JsonResponse
    {
        $this->portalService->markAllNotificationsRead($request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => 0,
                'message' => 'All notifications marked as read.',
            ]);
        }

        return back()->with('success', 'All notifications marked as read.');
    }

    public function feedback(Request $request): View
    {
        $customer = $request->user()->customerProfile;

        $eligibleComplaints = $customer->complaints()
            ->with(['worksite', 'category'])
            ->whereIn('current_status', [ComplaintStatus::Completed->value, ComplaintStatus::Resolved->value, ComplaintStatus::Closed->value])
            ->doesntHave('feedback')
            ->latest('resolved_at')
            ->get();

        $submittedFeedback = $customer->feedback()
            ->with(['complaint.worksite'])
            ->latest('submitted_at')
            ->paginate(10);

        return view('customer.feedback.index', compact('eligibleComplaints', 'submittedFeedback'));
    }

    public function storeFeedback(StoreFeedbackRequest $request, Complaint $complaint): RedirectResponse
    {
        $this->portalService->submitFeedback(
            $request->user()->customerProfile,
            $complaint,
            $request->validated()
        );

        return back()->with('success', 'Thank you! Your feedback has been recorded.');
    }
}
