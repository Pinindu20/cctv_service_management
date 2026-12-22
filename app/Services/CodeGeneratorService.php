<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CodeGeneratorService
{
    public function nextCustomerCode(): string
    {
        return $this->nextCode('customer', 'CUS-', 6);
    }

    public function nextWorksiteCode(): string
    {
        return $this->nextCode('worksite', 'SITE-', 6);
    }

    public function nextTechnicianCode(): string
    {
        return $this->nextCode('technician', 'TECH-', 6);
    }

    public function nextComplaintCode(): string
    {
        return $this->nextCode('complaint', 'CMP-', 6);
    }

    public function nextVisitCode(): string
    {
        return $this->nextCode('service_visit', 'VST-', 6);
    }

    public function nextReportCode(): string
    {
        return $this->nextCode('service_report', 'RPT-', 6);
    }

    public function nextAssetCode(): string
    {
        return $this->nextCode('customer_asset', 'AST-', 6);
    }

    public function nextQuotationCode(): string
    {
        return $this->nextCode('quotation', 'QTN-', 6);
    }

    public function nextInvoiceCode(): string
    {
        return $this->nextCode('invoice', 'INV-', 6);
    }

    /**
     * Atomically increments a named sequence row under a pessimistic row lock
     * so concurrent requests never generate duplicate business codes.
     */
    public function nextCode(string $sequenceKey, string $prefix, int $padLength = 6): string
    {
        return DB::transaction(function () use ($sequenceKey, $prefix, $padLength): string {
            $now = now();

            DB::table('code_sequences')->insertOrIgnore([
                'sequence_key' => $sequenceKey,
                'current_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row = DB::table('code_sequences')
                ->where('sequence_key', $sequenceKey)
                ->lockForUpdate()
                ->first();

            $nextValue = ((int) $row->current_value) + 1;

            DB::table('code_sequences')
                ->where('sequence_key', $sequenceKey)
                ->update([
                    'current_value' => $nextValue,
                    'updated_at' => $now,
                ]);

            return $prefix.str_pad((string) $nextValue, $padLength, '0', STR_PAD_LEFT);
        });
    }
}
