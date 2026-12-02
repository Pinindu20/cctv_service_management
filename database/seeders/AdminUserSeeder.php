<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $name = config('service_management.admin.name');
        $email = config('service_management.admin.email');
        $password = config('service_management.admin.password');

        if (blank($name) || blank($email) || blank($password)) {
            throw new RuntimeException(
                'Initial admin credentials are missing. Configure ADMIN_NAME, ADMIN_EMAIL, and ADMIN_PASSWORD in your environment.'
            );
        }

        $adminRole = Role::query()->firstOrCreate([
            'name' => UserRole::Admin->value,
            'guard_name' => 'web',
        ]);

        $admin = User::withTrashed()->where('email', $email)->first();

        if (! $admin) {
            $admin = User::query()->create([
                'primary_role_id' => $adminRole->id,
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'is_active' => true,
            ]);
        } else {
            if ($admin->trashed()) {
                $admin->restore();
            }

            $admin->forceFill([
                'primary_role_id' => $adminRole->id,
                'name' => $name,
                'is_active' => true,
                'deactivated_at' => null,
                'email_verified_at' => $admin->email_verified_at ?? now(),
            ])->save();
        }

        $admin->syncRoles([$adminRole]);
    }
}
