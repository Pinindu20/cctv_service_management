<?php

namespace Database\Seeders;

use App\Models\Material;
use Illuminate\Database\Seeder;

class MaterialSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [
                'name' => 'Cat6 Outdoor UTP Cable',
                'part_code' => 'CAB-CAT6-OUT',
                'default_unit' => 'meters',
                'default_unit_cost' => 185.00,
                'description' => 'UV-resistant outdoor Cat6 shielded twisted pair cable.',
            ],
            [
                'name' => 'Cat6 Indoor UTP Cable',
                'part_code' => 'CAB-CAT6-IN',
                'default_unit' => 'meters',
                'default_unit_cost' => 125.00,
                'description' => 'Standard indoor Cat6 UTP network cable.',
            ],
            [
                'name' => 'RJ45 Modular Plug (Cat6)',
                'part_code' => 'CON-RJ45-C6',
                'default_unit' => 'pcs',
                'default_unit_cost' => 45.00,
                'description' => '8P8C shielded RJ45 crimp connector.',
            ],
            [
                'name' => 'BNC Crimp Connector',
                'part_code' => 'CON-BNC-01',
                'default_unit' => 'pcs',
                'default_unit_cost' => 140.00,
                'description' => 'Coaxial BNC male connector for analog HD cameras.',
            ],
            [
                'name' => 'DC 12V 2A Power Adapter',
                'part_code' => 'PWR-12V-2A',
                'default_unit' => 'pcs',
                'default_unit_cost' => 1150.00,
                'description' => 'Regulated 12V 2A DC power supply for single CCTV camera.',
            ],
            [
                'name' => 'DC 12V 5A Central Power Supply',
                'part_code' => 'PWR-12V-5A',
                'default_unit' => 'pcs',
                'default_unit_cost' => 2850.00,
                'description' => 'Multi-channel 12V 5A DC power supply unit.',
            ],
            [
                'name' => 'RG59 + 2C Power Coaxial Cable',
                'part_code' => 'CAB-RG59-PWR',
                'default_unit' => 'meters',
                'default_unit_cost' => 160.00,
                'description' => 'Siamese coaxial video + 12V DC power cable.',
            ],
            [
                'name' => '20mm PVC Conduit Pipe',
                'part_code' => 'CON-PVC-20',
                'default_unit' => 'meters',
                'default_unit_cost' => 110.00,
                'description' => 'Protective 20mm electrical/network PVC conduit.',
            ],
            [
                'name' => 'Waterproof Junction Box (IP65)',
                'part_code' => 'BOX-WP-IP65',
                'default_unit' => 'pcs',
                'default_unit_cost' => 480.00,
                'description' => 'Weatherproof outdoor camera termination box.',
            ],
            [
                'name' => 'PoE Injector 48V Gigabit',
                'part_code' => 'POE-INJ-48G',
                'default_unit' => 'pcs',
                'default_unit_cost' => 3400.00,
                'description' => '802.3af/at Gigabit PoE injector for IP cameras & APs.',
            ],
            [
                'name' => 'HD Video Balun Pair',
                'part_code' => 'BAL-HD-PAIR',
                'default_unit' => 'pairs',
                'default_unit_cost' => 550.00,
                'description' => 'Passive HD-CVI/TVI/AHD twisted pair video balun.',
            ],
            [
                'name' => '2TB Surveillance Hard Drive',
                'part_code' => 'HDD-SURV-2TB',
                'default_unit' => 'pcs',
                'default_unit_cost' => 24500.00,
                'description' => '24/7 continuous-recording NVR/DVR surveillance HDD.',
            ],
        ];

        foreach ($defaults as $item) {
            Material::query()->updateOrCreate(
                ['name' => $item['name']],
                [
                    'part_code' => $item['part_code'],
                    'default_unit' => $item['default_unit'],
                    'default_unit_cost' => $item['default_unit_cost'],
                    'description' => $item['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
