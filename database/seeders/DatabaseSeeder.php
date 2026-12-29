<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            GeoLocationSeeder::class,
            TechnicianPositionSeeder::class,
            ComplaintLookupSeeder::class,
            MaterialSeeder::class,
            ExpenseSeeder::class,
            CompanyDetailSeeder::class,
            BankAndBranchSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
