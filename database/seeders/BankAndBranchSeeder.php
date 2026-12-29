<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\Branch;
use Illuminate\Database\Seeder;

class BankAndBranchSeeder extends Seeder
{
    public function run(): void
    {
        $commonBranches = [
            'Head Office',
            'Colombo Fort',
            'Kollupitiya',
            'Bambalapitiya',
            'Dehiwala',
            'Nugegoda',
            'Maharagama',
            'Nawala',
            'Borella',
            'Kiribathgoda',
            'Kadawatha',
            'Wattala',
            'Negombo',
            'Gampaha',
            'Moratuwa',
            'Panadura',
            'Kalutara',
            'Kandy',
            'Peradeniya',
            'Matale',
            'Kurunegala',
            'Galle',
            'Matara',
            'Ratnapura',
            'Kegalle',
            'Anuradhapura',
            'Badulla',
            'Jaffna',
            'Batticaloa',
            'Trincomalee',
        ];

        $banks = [
            [
                'name' => 'Bank of Ceylon',
                'code' => '7010',
                'branches' => $commonBranches,
            ],
            [
                'name' => 'Commercial Bank of Ceylon PLC',
                'code' => '7056',
                'branches' => $commonBranches,
            ],
            [
                'name' => 'Hatton National Bank PLC',
                'code' => '7083',
                'branches' => $commonBranches,
            ],
            [
                'name' => "People's Bank",
                'code' => '7135',
                'branches' => $commonBranches,
            ],
            [
                'name' => 'Sampath Bank PLC',
                'code' => '7278',
                'branches' => $commonBranches,
            ],
            [
                'name' => 'Seylan Bank PLC',
                'code' => '7287',
                'branches' => $commonBranches,
            ],
            [
                'name' => 'Nations Trust Bank PLC',
                'code' => '7162',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Maharagama',
                    'Nawala',
                    'Borella',
                    'Kiribathgoda',
                    'Wattala',
                    'Negombo',
                    'Gampaha',
                    'Moratuwa',
                    'Panadura',
                    'Kandy',
                    'Kurunegala',
                    'Galle',
                    'Matara',
                    'Ratnapura',
                    'Jaffna',
                ],
            ],
            [
                'name' => 'National Development Bank PLC',
                'code' => '7214',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Maharagama',
                    'Nawala',
                    'Borella',
                    'Kiribathgoda',
                    'Kadawatha',
                    'Wattala',
                    'Negombo',
                    'Gampaha',
                    'Moratuwa',
                    'Panadura',
                    'Kalutara',
                    'Kandy',
                    'Kurunegala',
                    'Galle',
                    'Matara',
                    'Ratnapura',
                    'Kegalle',
                    'Anuradhapura',
                    'Badulla',
                    'Jaffna',
                ],
            ],
            [
                'name' => 'DFCC Bank PLC',
                'code' => '7454',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Maharagama',
                    'Nawala',
                    'Borella',
                    'Kiribathgoda',
                    'Kadawatha',
                    'Wattala',
                    'Negombo',
                    'Gampaha',
                    'Moratuwa',
                    'Panadura',
                    'Kalutara',
                    'Kandy',
                    'Kurunegala',
                    'Galle',
                    'Matara',
                    'Ratnapura',
                    'Kegalle',
                    'Anuradhapura',
                    'Badulla',
                    'Jaffna',
                    'Batticaloa',
                ],
            ],
            [
                'name' => 'Pan Asia Banking Corporation PLC',
                'code' => '7311',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Maharagama',
                    'Borella',
                    'Kiribathgoda',
                    'Kadawatha',
                    'Wattala',
                    'Negombo',
                    'Gampaha',
                    'Moratuwa',
                    'Panadura',
                    'Kandy',
                    'Kurunegala',
                    'Galle',
                    'Matara',
                    'Ratnapura',
                    'Kegalle',
                    'Anuradhapura',
                    'Jaffna',
                ],
            ],
            [
                'name' => 'Union Bank of Colombo PLC',
                'code' => '7302',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Maharagama',
                    'Borella',
                    'Kiribathgoda',
                    'Wattala',
                    'Negombo',
                    'Gampaha',
                    'Moratuwa',
                    'Panadura',
                    'Kandy',
                    'Kurunegala',
                    'Galle',
                    'Matara',
                    'Ratnapura',
                    'Jaffna',
                ],
            ],
            [
                'name' => 'National Savings Bank',
                'code' => '7719',
                'branches' => $commonBranches,
            ],
            [
                'name' => 'Cargills Bank PLC',
                'code' => '7481',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Maharagama',
                    'Nawala',
                    'Kiribathgoda',
                    'Kadawatha',
                    'Wattala',
                    'Negombo',
                    'Gampaha',
                    'Moratuwa',
                    'Panadura',
                    'Kalutara',
                    'Kandy',
                    'Kurunegala',
                    'Galle',
                    'Matara',
                    'Ratnapura',
                    'Jaffna',
                ],
            ],
            [
                'name' => 'Amana Bank PLC',
                'code' => '7463',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Borella',
                    'Wattala',
                    'Negombo',
                    'Gampaha',
                    'Panadura',
                    'Kalutara',
                    'Kandy',
                    'Matale',
                    'Kurunegala',
                    'Galle',
                    'Matara',
                    'Ratnapura',
                    'Kegalle',
                    'Batticaloa',
                    'Trincomalee',
                ],
            ],
            [
                'name' => 'Standard Chartered Bank',
                'code' => '7038',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Kandy',
                ],
            ],
            [
                'name' => 'HSBC Sri Lanka',
                'code' => '7092',
                'branches' => [
                    'Head Office',
                    'Colombo Fort',
                    'Kollupitiya',
                    'Bambalapitiya',
                    'Dehiwala',
                    'Nugegoda',
                    'Wattala',
                    'Moratuwa',
                    'Kandy',
                ],
            ],
        ];

        $bankCount = 0;
        $branchCount = 0;

        foreach ($banks as $bankData) {
            $bank = Bank::query()->updateOrCreate(
                ['name' => $bankData['name']],
                [
                    'code' => $bankData['code'],
                    'is_active' => true,
                ]
            );
            $bankCount++;

            foreach ($bankData['branches'] as $index => $branchName) {
                $branchCode = sprintf('%s-%03d', $bankData['code'], $index + 1);
                Branch::query()->updateOrCreate(
                    [
                        'bank_id' => $bank->id,
                        'name' => $branchName,
                    ],
                    [
                        'code' => $branchCode,
                        'is_active' => true,
                    ]
                );
                $branchCount++;
            }
        }

        if ($this->command) {
            $this->command->info("Banks & branches seeded successfully ({$bankCount} banks, {$branchCount} branches).");
        }
    }
}
