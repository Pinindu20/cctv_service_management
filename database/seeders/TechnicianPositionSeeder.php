<?php

namespace Database\Seeders;

use App\Models\TechnicianPosition;
use Illuminate\Database\Seeder;

class TechnicianPositionSeeder extends Seeder
{
    public function run(): void
    {
        $positions = [
            ['code' => 'CCTV_TECH', 'name' => 'CCTV Technician', 'level' => 1, 'description' => 'Camera mounting, cabling, power supply, and DVR/NVR installation.'],
            ['code' => 'NET_TECH', 'name' => 'Network Technician', 'level' => 2, 'description' => 'Structured LAN cabling, PoE switching, and access point setup.'],
            ['code' => 'SR_CCTV_TECH', 'name' => 'Senior CCTV Technician', 'level' => 3, 'description' => 'Multi-site IP surveillance architecture, NVR failover, and diagnostics.'],
            ['code' => 'FIBER_TECH', 'name' => 'Fiber Optic Technician', 'level' => 3, 'description' => 'Fiber splicing, OTDR testing, and backbone link restoration.'],
            ['code' => 'NET_ENG', 'name' => 'Network Engineer', 'level' => 4, 'description' => 'Enterprise VLANs, firewalls, routing, and wireless controller management.'],
            ['code' => 'TECH_SUPERVISOR', 'name' => 'Technical Supervisor', 'level' => 5, 'description' => 'Field team oversight, complex escalations, and quality sign-offs.'],
        ];

        foreach ($positions as $position) {
            TechnicianPosition::query()->updateOrCreate(
                ['code' => $position['code']],
                [
                    'name' => $position['name'],
                    'level' => $position['level'],
                    'description' => $position['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
