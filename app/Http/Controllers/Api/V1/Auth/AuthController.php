<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterCustomerRequest;
use App\Http\Requests\Auth\RegisterTechnicianRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\AuthService;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AuthService $authService,
        private readonly ProfileService $profileService,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authService->verifyCredentials(
            $request->string('identifier')->toString(),
            $request->string('password')->toString(),
        );

        $deviceName = $request->string('device_name')->toString() ?: 'mobile-client';
        $roleValue = $user->roleEnum()?->value ?? 'user';
        $token = $user->createToken($deviceName, ["role:{$roleValue}"])->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ], 'Authenticated successfully.');
    }

    public function registerCustomer(RegisterCustomerRequest $request): JsonResponse
    {
        $user = $this->authService->registerCustomer($request->validated());
        $deviceName = $request->string('device_name')->toString() ?: 'customer-mobile';
        $token = $user->createToken($deviceName, ['role:customer'])->plainTextToken;

        return $this->createdResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ], 'Customer registered successfully. Please verify your email address.');
    }

    public function registerTechnician(RegisterTechnicianRequest $request): JsonResponse
    {
        $user = $this->authService->registerTechnician($request->validated());
        $deviceName = $request->string('device_name')->toString() ?: 'technician-mobile';
        $token = $user->createToken($deviceName, ['role:technician'])->plainTextToken;

        return $this->createdResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ], 'Technician registration submitted and pending administrator approval.');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return $this->successResponse(null, 'Logged out successfully.');
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return $this->successResponse(null, 'Logged out from all devices.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'primaryRole',
            'customerProfile.worksites.district',
            'customerProfile.worksites.town',
            'technicianProfile.position',
            'technicianProfile.district',
            'technicianProfile.town',
        ]);

        return $this->successResponse(new UserResource($user));
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->profileService->updateProfile($request->user(), $request->validated());

        return $this->successResponse(new UserResource($user), 'Profile updated successfully.');
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $currentTokenId = $request->user()->currentAccessToken()?->id;

        $this->authService->changePassword(
            $request->user(),
            $request->string('password')->toString(),
            $currentTokenId
        );

        return $this->successResponse(null, 'Password changed successfully.');
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $status = $this->authService->sendPasswordResetLink($request->string('email')->toString());

        if ($status !== Password::RESET_LINK_SENT) {
            return $this->errorResponse(__($status), 'PASSWORD_RESET_FAILED', 422);
        }

        return $this->successResponse(null, __($status));
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = $this->authService->resetPassword(
            $request->only('email', 'password', 'password_confirmation', 'token')
        );

        if ($status !== Password::PASSWORD_RESET) {
            return $this->errorResponse(__($status), 'PASSWORD_RESET_FAILED', 422);
        }

        return $this->successResponse(null, __($status));
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->successResponse(null, 'Email is already verified.');
        }

        $user->sendEmailVerificationNotification();

        return $this->successResponse(null, 'Verification link sent.');
    }
}
