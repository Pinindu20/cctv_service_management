<?php

namespace Database\Seeders;

use App\Models\CompanyDetail;
use Illuminate\Database\Seeder;

class CompanyDetailSeeder extends Seeder
{
    public function run(): void
    {
        if (CompanyDetail::query()->exists()) {
            return;
        }

        CompanyDetail::query()->create([
            'company_name' => 'NetWatch CCTV & Network Solutions',
            'tagline' => 'CCTV Surveillance & Network Engineering Services',
            'address_line_1' => 'No. 42, Galle Road',
            'address_line_2' => 'Colombo 03',
            'city' => 'Colombo',
            'phone' => '+94 11 234 5678',
            'email' => 'info@netwatchsolutions.lk',
            'website' => 'https://netwatchsolutions.lk',
            'registration_number' => 'PV-00248190',
            'currency_symbol' => 'LKR',
            'quotation_terms' => "1. This quotation is valid for 14 days from the issued date.\n2. Prices include listed materials and service charges only.\n3. Additional materials or site modifications will be billed separately with approval.",
            'invoice_terms' => "1. Payment is due within 7 days of the invoice date.\n2. Please reference the invoice number with all bank transfers or receipts.\n3. Warranty applies strictly to supplied equipment as per manufacturer terms.",
        ]);
    }
}
