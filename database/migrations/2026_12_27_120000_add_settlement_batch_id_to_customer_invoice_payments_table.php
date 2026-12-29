<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->string('settlement_batch_id', 36)->nullable()->after('customer_id');
            $table->index('settlement_batch_id');
        });
    }

    public function down(): void
    {
        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->dropIndex(['settlement_batch_id']);
            $table->dropColumn('settlement_batch_id');
        });
    }
};
