<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_details', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name', 180);
            $table->string('tagline', 255)->nullable();
            $table->string('address_line_1', 255)->nullable();
            $table->string('address_line_2', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 180)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('currency_symbol', 15)->default('LKR');
            $table->text('quotation_terms')->nullable();
            $table->text('invoice_terms')->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->decimal('default_price', 10, 2)->nullable();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('service_report_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_visit_id')->constrained('service_visits')->cascadeOnDelete();
            $table->foreignId('service_report_id')->nullable()->constrained('service_reports')->cascadeOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->string('expense_name', 150);
            $table->decimal('price', 10, 2);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('service_reports', function (Blueprint $table): void {
            $table->string('billing_document_type', 20)->nullable()->index()->after('submitted_at');
            $table->string('billing_document_number', 40)->nullable()->unique()->after('billing_document_type');
            $table->timestamp('billing_document_generated_at')->nullable()->after('billing_document_number');
        });
    }

    public function down(): void
    {
        Schema::table('service_reports', function (Blueprint $table): void {
            $table->dropColumn([
                'billing_document_type',
                'billing_document_number',
                'billing_document_generated_at',
            ]);
        });

        Schema::dropIfExists('service_report_expenses');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('company_details');
    }
};
