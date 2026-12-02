<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterTechnicianRequest;
use App\Models\District;
use App\Models\TechnicianPosition;
use App\Models\Town;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TechnicianRegistrationController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function create(): View
    {
        $districts = District::query()->active()->orderBy('name')->get(['id', 'name']);
        $towns = Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name']);
        $positions = TechnicianPosition::query()->active()->orderBy('level')->orderBy('name')->get(['id', 'name']);

        return view('auth.register-technician', compact('districts', 'towns', 'positions'));
    }

    public function store(RegisterTechnicianRequest $request): RedirectResponse
    {
        $user = $this->authService->registerTechnician($request->validated());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice')
            ->with('success', 'Technician registration submitted! Your account is pending administrator approval. Please verify your email address.');
    }
}
