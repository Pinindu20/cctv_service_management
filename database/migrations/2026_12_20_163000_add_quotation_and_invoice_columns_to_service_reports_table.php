<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_reports', function (Blueprint $table): void {
            $table->string('quotation_number', 40)->nullable()->unique()->after('billing_document_generated_at');
            $table->timestamp('quotation_generated_at')->nullable()->after('quotation_number');
            $table->string('invoice_number', 40)->nullable()->unique()->after('quotation_generated_at');
            $table->timestamp('invoice_generated_at')->nullable()->after('invoice_number');
        });

        DB::table('service_reports')
            ->where('billing_document_type', 'quotation')
            ->whereNotNull('billing_document_number')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('service_reports')
                        ->where('id', $row->id)
                        ->update([
                            'quotation_number' => $row->billing_document_number,
                            'quotation_generated_at' => $row->billing_document_generated_at ?? $row->submitted_at,
                        ]);
                }
            });

        DB::table('service_reports')
            ->where('billing_document_type', 'invoice')
            ->whereNotNull('billing_document_number')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('service_reports')
                        ->where('id', $row->id)
                        ->update([
                            'invoice_number' => $row->billing_document_number,
                            'invoice_generated_at' => $row->billing_document_generated_at ?? $row->submitted_at,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('service_reports', function (Blueprint $table): void {
            $table->dropColumn([
                'quotation_number',
                'quotation_generated_at',
                'invoice_number',
                'invoice_generated_at',
            ]);
        });
    }
};
