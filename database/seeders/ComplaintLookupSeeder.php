<?php

namespace Database\Seeders;

use App\Models\ComplaintCategory;
use App\Models\ComplaintPriority;
use App\Models\ComplaintServiceType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ComplaintLookupSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'CCTV',
                'slug' => 'cctv',
                'description' => 'IP/analog cameras, DVR/NVR recorders, video feeds, and surveillance storage.',
                'sort_order' => 1,
                'service_types' => [
                    ['name' => 'Camera Not Working', 'duration' => 60, 'sla' => 24],
                    ['name' => 'DVR/NVR Issues', 'duration' => 90, 'sla' => 12],
                    ['name' => 'No Video Signal', 'duration' => 60, 'sla' => 12],
                    ['name' => 'Recording Issues', 'duration' => 75, 'sla' => 24],
                    ['name' => 'Remote Viewing Issues', 'duration' => 45, 'sla' => 24],
                    ['name' => 'Camera Installation', 'duration' => 180, 'sla' => 48],
                ],
            ],
            [
                'name' => 'Network',
                'slug' => 'network',
                'description' => 'Internet uplinks, routers, PoE switches, Wi-Fi access points, and LAN cabling.',
                'sort_order' => 2,
                'service_types' => [
                    ['name' => 'Internet Issues', 'duration' => 60, 'sla' => 12],
                    ['name' => 'Router Configuration', 'duration' => 60, 'sla' => 24],
                    ['name' => 'Switch Problems', 'duration' => 90, 'sla' => 12],
                    ['name' => 'Wi-Fi Problems', 'duration' => 60, 'sla' => 24],
                    ['name' => 'LAN Issues', 'duration' => 90, 'sla' => 24],
                    ['name' => 'Network Installation', 'duration' => 180, 'sla' => 48],
                ],
            ],
        ];

        foreach ($categories as $catData) {
            $category = ComplaintCategory::query()->updateOrCreate(
                ['slug' => $catData['slug']],
                [
                    'name' => $catData['name'],
                    'description' => $catData['description'],
                    'sort_order' => $catData['sort_order'],
                    'is_active' => true,
                ]
            );

            foreach ($catData['service_types'] as $typeData) {
                $slug = Str::slug($catData['slug'].'-'.$typeData['name']);

                ComplaintServiceType::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'category_id' => $category->id,
                        'name' => $typeData['name'],
                        'estimated_duration_minutes' => $typeData['duration'],
                        'default_sla_hours' => $typeData['sla'],
                        'is_active' => true,
                    ]
                );
            }
        }

        $priorities = [
            [
                'name' => 'Low',
                'code' => 'low',
                'severity_rank' => 1,
                'sla_response_hours' => 24,
                'sla_resolution_hours' => 72,
                'color_hex' => '#64748b',
            ],
            [
                'name' => 'Normal',
                'code' => 'normal',
                'severity_rank' => 2,
                'sla_response_hours' => 12,
                'sla_resolution_hours' => 48,
                'color_hex' => '#2563eb',
            ],
            [
                'name' => 'High',
                'code' => 'high',
                'severity_rank' => 3,
                'sla_response_hours' => 4,
                'sla_resolution_hours' => 24,
                'color_hex' => '#d97706',
            ],
            [
                'name' => 'Urgent',
                'code' => 'urgent',
                'severity_rank' => 4,
                'sla_response_hours' => 2,
                'sla_resolution_hours' => 8,
                'color_hex' => '#dc2626',
            ],
        ];

        foreach ($priorities as $priority) {
            ComplaintPriority::query()->updateOrCreate(
                ['severity_rank' => $priority['severity_rank']],
                [
                    'name' => $priority['name'],
                    'code' => $priority['code'],
                    'sla_response_hours' => $priority['sla_response_hours'],
                    'sla_resolution_hours' => $priority['sla_resolution_hours'],
                    'color_hex' => $priority['color_hex'],
                    'is_active' => true,
                ]
            );
        }
    }
}
