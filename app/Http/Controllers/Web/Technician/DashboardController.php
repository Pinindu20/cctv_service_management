<?php

namespace App\Http\Controllers\Web\Technician;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load([
            'technicianProfile.position',
            'technicianProfile.district',
            'technicianProfile.town',
        ]);

        $technician = $user->technicianProfile;

        return view('technician.dashboard', compact('user', 'technician'));
    }
}
