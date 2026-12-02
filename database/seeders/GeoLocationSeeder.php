<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Town;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class GeoLocationSeeder extends Seeder
{
    public function run(): void
    {
        $filePath = database_path(
            'seeders/data/sri_lanka_cities.json'
        );

        if (!File::exists($filePath)) {
            throw new RuntimeException(
                'Sri Lanka cities JSON file not found: ' . $filePath
            );
        }

        $data = json_decode(
            File::get($filePath),
            true
        );

        if (!is_array($data)) {
            throw new RuntimeException(
                'Invalid Sri Lanka cities JSON file.'
            );
        }

        $districtCodes = [
            'Colombo'       => 'CMB',
            'Gampaha'       => 'GMP',
            'Kalutara'      => 'KLT',
            'Kandy'         => 'KDY',
            'Matale'        => 'MTL',
            'Nuwara Eliya'  => 'NUE',
            'Galle'         => 'GLL',
            'Matara'        => 'MTR',
            'Hambantota'    => 'HMB',
            'Jaffna'        => 'JAF',
            'Kilinochchi'   => 'KLC',
            'Mannar'        => 'MNR',
            'Vavuniya'      => 'VAV',
            'Mullaitivu'    => 'MLT',
            'Batticaloa'    => 'BTC',
            'Ampara'        => 'AMP',
            'Trincomalee'   => 'TRC',
            'Kurunegala'    => 'KRG',
            'Puttalam'      => 'PTL',
            'Anuradhapura'  => 'ANU',
            'Polonnaruwa'   => 'POL',
            'Badulla'       => 'BDL',
            'Monaragala'    => 'MNRG',
            'Ratnapura'     => 'RTP',
            'Kegalle'       => 'KEG',
        ];

        $districtCount = 0;
        $townCount = 0;

        foreach ($districtCodes as $districtName => $code) {

            // Find district data from JSON
            $towns = $data[$districtName] ?? [];

            if (empty($towns)) {
                $this->command->warn(
                    "No town records found for {$districtName}"
                );

                // Still create the district
                $district = District::updateOrCreate(
                    ['name' => $districtName],
                    [
                        'code' => $code,
                        'is_active' => true,
                    ]
                );

                $districtCount++;
                continue;
            }

            $district = District::updateOrCreate(
                ['name' => $districtName],
                [
                    'code' => $code,
                    'is_active' => true,
                ]
            );

            $districtCount++;

            foreach ($towns as $town) {

                $townName = is_string($town)
                    ? $town
                    : (
                        $town['name']
                        ?? $town['city']
                        ?? $town['town']
                        ?? null
                    );

                if (empty($townName)) {
                    continue;
                }

                $postalCode = is_array($town)
                    ? (
                        $town['postal_code']
                        ?? $town['postcode']
                        ?? $town['code']
                        ?? null
                    )
                    : null;

                Town::updateOrCreate(
                    [
                        'district_id' => $district->id,
                        'name' => trim($townName),
                    ],
                    [
                        'postal_code' => $postalCode,
                        'is_active' => true,
                    ]
                );

                $townCount++;
            }
        }

        $this->command->info('Sri Lanka GeoLocation Seeding Completed!');
        $this->command->info("Districts: {$districtCount}");
        $this->command->info("Towns processed: {$townCount}");
    }
}
