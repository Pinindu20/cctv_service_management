<?php

namespace App\Services;

use App\Enums\CustomerType;
use App\Enums\NotificationEventType;
use App\Enums\TechnicianApprovalStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class AuthService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly NotificationDispatchService $notifier,
    ) {}

    /**
     * Authenticate a user by email or mobile phone and verify active status.
     *
     * @throws ValidationException
     * @throws DomainException
     */
    public function verifyCredentials(string $identifier, string $password): User
    {
        $normalized = trim($identifier);

        $user = User::query()
            ->with(['primaryRole', 'technicianProfile', 'customerProfile'])
            ->where(function ($query) use ($normalized): void {
                $query->where('email', $normalized)
                    ->orWhere('phone', $normalized);
            })
            ->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            Log::channel('security')->warning('Failed login attempt.', [
                'identifier' => $normalized,
            ]);

            throw ValidationException::withMessages([
                'identifier' => [__('auth.failed')],
            ]);
        }

        if (! $user->is_active) {
            Log::channel('security')->warning('Inactive account login blocked.', [
                'user_id' => $user->id,
            ]);

            throw new DomainException(
                'Your account has been deactivated. Please contact an administrator.',
                'ACCOUNT_INACTIVE',
                403
            );
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    /**
     * @param  array{name: string, email: string, phone: string, password: string}  $data
     */
    public function registerCustomer(array $data): User
    {
        $user = DB::transaction(function () use ($data): User {
            $role = Role::query()->firstOrCreate([
                'name' => UserRole::Customer->value,
                'guard_name' => 'web',
            ]);

            $user = User::query()->create([
                'primary_role_id' => $role->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'is_active' => true,
                'email_verified_at' => null,
            ]);

            $user->syncRoles([$role]);

            Customer::query()->create([
                'user_id' => $user->id,
                'customer_code' => $this->codeGenerator->nextCustomerCode(),
                'customer_type' => CustomerType::Individual,
            ]);

            return $user->load(['primaryRole', 'customerProfile']);
        });

        DB::afterCommit(static fn () => event(new Registered($user)));

        return $user;
    }

    /**
     * @param  array{
     *   name: string,
     *   email: string,
     *   nic: string,
     *   phone: string,
     *   address: string,
     *   district_id: int|string,
     *   town_id: int|string,
     *   registration_number?: string|null,
     *   position_id: int|string,
     *   password: string
     * }  $data
     */
    public function registerTechnician(array $data): User
    {
        $user = DB::transaction(function () use ($data): User {
            $role = Role::query()->firstOrCreate([
                'name' => UserRole::Technician->value,
                'guard_name' => 'web',
            ]);

            $user = User::query()->create([
                'primary_role_id' => $role->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'is_active' => true,
                'email_verified_at' => null,
            ]);

            $user->syncRoles([$role]);

            Technician::query()->create([
                'user_id' => $user->id,
                'position_id' => (int) $data['position_id'],
                'district_id' => (int) $data['district_id'],
                'town_id' => (int) $data['town_id'],
                'employee_code' => $this->codeGenerator->nextTechnicianCode(),
                'nic' => strtoupper(trim($data['nic'])),
                'address' => $data['address'],
                'registration_number' => $data['registration_number'] ?? null,
                'approval_status' => TechnicianApprovalStatus::Pending,
            ]);

            return $user->load(['primaryRole', 'technicianProfile.position', 'technicianProfile.district', 'technicianProfile.town']);
        });

        DB::afterCommit(static fn () => event(new Registered($user)));

        $this->notifier->sendToAdmins(
            NotificationEventType::NewTechnicianRegistration,
            "New Technician Registration: {$user->name}",
            "{$user->name} ({$user->technicianProfile?->employee_code}) registered and requires approval.",
            [
                'technician_id' => $user->technicianProfile?->id,
                'employee_code' => $user->technicianProfile?->employee_code,
            ],
            "new_tech_reg:{$user->id}",
            true
        );

        $this->notifier->sendToAdmins(
            NotificationEventType::TechnicianApprovalRequest,
            "Technician Approval Request: {$user->technicianProfile?->employee_code}",
            "Review NIC & position credentials for {$user->name} in Admin -> Technicians.",
            [
                'technician_id' => $user->technicianProfile?->id,
                'employee_code' => $user->technicianProfile?->employee_code,
            ],
            "tech_approval_req:{$user->id}",
            false
        );

        return $user;
    }

    public function sendPasswordResetLink(string $email): string
    {
        return Password::broker()->sendResetLink(['email' => $email]);
    }

    /**
     * @param  array{token: string, email: string, password: string, password_confirmation: string}  $credentials
     */
    public function resetPassword(array $credentials): string
    {
        return Password::broker()->reset(
            $credentials,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );
    }

    public function changePassword(User $user, string $newPassword, ?int $exceptTokenId = null): void
    {
        $user->forceFill([
            'password' => Hash::make($newPassword),
            'remember_token' => Str::random(60),
        ])->save();

        if ($exceptTokenId !== null) {
            $user->tokens()->where('id', '!=', $exceptTokenId)->delete();
        }
    }
}
