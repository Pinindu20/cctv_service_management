<?php

namespace Database\Seeders;

use App\Models\Expense;
use Illuminate\Database\Seeder;

class ExpenseSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            [
                'name' => 'Transport & Fuel Charge',
                'default_price' => 1500.00,
                'description' => 'Site visit transport and fuel allowance.',
            ],
            [
                'name' => 'Site Inspection Fee',
                'default_price' => 2500.00,
                'description' => 'On-site technical inspection and diagnostics charge.',
            ],
            [
                'name' => 'Installation & Labor Charge',
                'default_price' => 5000.00,
                'description' => 'Technician labor charge for installation and cabling.',
            ],
            [
                'name' => 'Emergency Call-Out Charge',
                'default_price' => 3500.00,
                'description' => 'Priority after-hours or urgent dispatch fee.',
            ],
            [
                'name' => 'Scaffolding / Ladder Rental',
                'default_price' => 2000.00,
                'description' => 'High-elevation access equipment rental.',
            ],
            [
                'name' => 'Configuration & Commissioning',
                'default_price' => 3000.00,
                'description' => 'NVR/DVR, router, and remote viewing configuration.',
            ],
        ];

        foreach ($items as $item) {
            Expense::query()->firstOrCreate(
                ['name' => $item['name']],
                [
                    'default_price' => $item['default_price'],
                    'description' => $item['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
