<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_billing_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->nullable()->constrained('technicians')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('worksite_id')->nullable()->constrained('customer_worksites')->nullOnDelete();
            $table->string('customer_mode', 20)->default('walk_in')->index();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 40)->nullable();
            $table->string('customer_email', 150)->nullable();
            $table->string('customer_address', 500)->nullable();
            $table->string('title', 200);
            $table->text('notes')->nullable();
            $table->string('document_type', 20)->default('invoice')->index();
            $table->string('quotation_number', 40)->nullable()->unique();
            $table->timestamp('quotation_generated_at')->nullable();
            $table->string('invoice_number', 40)->nullable()->unique();
            $table->timestamp('invoice_generated_at')->nullable();
            $table->decimal('materials_subtotal', 12, 2)->default(0);
            $table->decimal('expenses_subtotal', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->timestamp('issued_at')->index();
            $table->timestamps();
            $table->index('customer_id');
            $table->index('technician_id');
        });

        Schema::create('direct_billing_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('direct_billing_document_id')
                ->constrained('direct_billing_documents')
                ->cascadeOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->string('material_name', 150);
            $table->string('part_code', 60)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 30)->default('pcs');
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('direct_billing_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('direct_billing_document_id')
                ->constrained('direct_billing_documents')
                ->cascadeOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->string('expense_name', 150);
            $table->decimal('price', 12, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('customer_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('service_report_id')->nullable()->change();
            $table->foreignId('direct_billing_document_id')
                ->nullable()
                ->unique()
                ->after('service_report_id')
                ->constrained('direct_billing_documents')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('direct_billing_document_id');
            $table->unsignedBigInteger('service_report_id')->nullable(false)->change();
        });

        Schema::dropIfExists('direct_billing_expenses');
        Schema::dropIfExists('direct_billing_materials');
        Schema::dropIfExists('direct_billing_documents');
    }
};
