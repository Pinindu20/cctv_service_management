<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'users.view',
            'users.manage',
            'technicians.approve',
            'worksites.manage_own',
            'complaints.create',
            'complaints.view_own',
            'complaints.manage_all',
            'complaints.accept',
            'jobs.start',
            'profile.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $adminRole = Role::query()->firstOrCreate([
            'name' => UserRole::Admin->value,
            'guard_name' => 'web',
        ]);
        $adminRole->syncPermissions($permissions);

        $customerRole = Role::query()->firstOrCreate([
            'name' => UserRole::Customer->value,
            'guard_name' => 'web',
        ]);
        $customerRole->syncPermissions([
            'worksites.manage_own',
            'complaints.create',
            'complaints.view_own',
            'profile.manage',
        ]);

        $technicianRole = Role::query()->firstOrCreate([
            'name' => UserRole::Technician->value,
            'guard_name' => 'web',
        ]);
        $technicianRole->syncPermissions([
            'complaints.accept',
            'jobs.start',
            'profile.manage',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
