<?php

namespace App\Http\Controllers\Web\Customer;

use App\Http\Controllers\Controller;
use App\Services\CustomerPortalService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly CustomerPortalService $portalService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $customer = $user->customerProfile;

        $summary = $this->portalService->getDashboardSummary($user, $customer);
        $worksites = $customer->worksites()->with(['district', 'town'])->withCount('contacts')->latest()->limit(5)->get();
        $recentComplaints = $customer->complaints()->with(['worksite', 'category', 'priority'])->latest()->limit(5)->get();
        $upcomingAppointments = $customer->serviceVisits()
            ->with(['worksite', 'technician.user'])
            ->latest('scheduled_start_at')
            ->limit(5)
            ->get();

        return view('customer.dashboard', compact('user', 'customer', 'summary', 'worksites', 'recentComplaints', 'upcomingAppointments'));
    }
}
