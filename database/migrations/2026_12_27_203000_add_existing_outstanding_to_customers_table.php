<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->decimal('existing_outstanding_amount', 12, 2)->default(0)->after('notes');
            $table->decimal('existing_outstanding_paid', 12, 2)->default(0)->after('existing_outstanding_amount');
            $table->decimal('existing_outstanding_remaining', 12, 2)->default(0)->after('existing_outstanding_paid');
            $table->timestamp('existing_outstanding_last_paid_at')->nullable()->after('existing_outstanding_remaining');
        });

        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->dropForeign(['customer_invoice_id']);
        });

        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_invoice_id')->nullable()->change();
        });

        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->foreign('customer_invoice_id')
                ->references('id')
                ->on('customer_invoices')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->dropForeign(['customer_invoice_id']);
        });

        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_invoice_id')->nullable(false)->change();
        });

        Schema::table('customer_invoice_payments', function (Blueprint $table): void {
            $table->foreign('customer_invoice_id')
                ->references('id')
                ->on('customer_invoices')
                ->cascadeOnDelete();
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn([
                'existing_outstanding_amount',
                'existing_outstanding_paid',
                'existing_outstanding_remaining',
                'existing_outstanding_last_paid_at',
            ]);
        });
    }
};
