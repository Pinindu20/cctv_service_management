<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterCustomerRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CustomerRegistrationController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function create(): View
    {
        return view('auth.register-customer');
    }

    public function store(RegisterCustomerRequest $request): RedirectResponse
    {
        $user = $this->authService->registerCustomer($request->validated());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice')
            ->with('success', 'Customer account created! Please verify your email address to access your portal.');
    }
}
