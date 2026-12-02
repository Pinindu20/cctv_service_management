<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\AdminScheduleAppointmentRequest;
use App\Http\Requests\Appointment\CancelVisitRequest;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\ServiceVisit;
use App\Models\Technician;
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
        $tz = config('app.timezone', 'Asia/Colombo');

        $filters = [
            'month' => $request->string('month')->toString() ?: now($tz)->format('Y-m'),
            'technician_id' => $request->input('technician_id'),
            'customer_id' => $request->input('customer_id'),
            'view_filter' => $request->string('view_filter')->toString() ?: 'all',
        ];

        $calendar = $this->schedulingService->getAdminCalendarData($filters);

        $technicians = Technician::query()
            ->approved()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->with(['user:id,name', 'position:id,name'])
            ->get();

        $customers = Customer::query()
            ->with('user:id,name')
            ->orderBy('customer_code')
            ->get(['id', 'user_id', 'customer_code']);

        return view('admin.appointments.index', array_merge($calendar, [
            'filters' => $filters,
            'technicians' => $technicians,
            'customers' => $customers,
        ]));
    }

    public function schedule(AdminScheduleAppointmentRequest $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validated();

        $visit = $this->schedulingService->adminScheduleAppointment(
            $complaint,
            (int) $data['technician_id'],
            $request->user(),
            $data
        );

        return back()->with('success', "Appointment {$visit->visit_number} scheduled cleanly for {$complaint->complaint_number}.");
    }

    public function cancelVisit(CancelVisitRequest $request, ServiceVisit $visit): RedirectResponse
    {
        $this->schedulingService->cancelVisit(
            $visit,
            $request->user(),
            $request->validated()['reason']
        );

        return back()->with('success', "Appointment {$visit->visit_number} cancelled.");
    }
}
