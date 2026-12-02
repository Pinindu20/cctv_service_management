<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Models\District;
use App\Models\Town;
use App\Services\AuthService;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profileService,
        private readonly AuthService $authService,
    ) {}

    public function edit(Request $request): View
    {
        $user = $request->user()->load([
            'primaryRole',
            'customerProfile',
            'technicianProfile.position',
            'technicianProfile.district',
            'technicianProfile.town',
        ]);

        $districts = $user->isTechnician()
            ? District::query()->active()->orderBy('name')->get(['id', 'name'])
            : collect();

        $towns = $user->isTechnician()
            ? Town::query()->active()->orderBy('name')->get(['id', 'district_id', 'name'])
            : collect();

        return view('profile.edit', compact('user', 'districts', 'towns'));
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $this->profileService->updateProfile($request->user(), $request->validated());

        return back()->with('success', 'Profile updated successfully.');
    }

    public function updatePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $this->authService->changePassword(
            $request->user(),
            $request->string('password')->toString(),
        );

        return back()->with('success', 'Your password has been updated.');
    }
}
