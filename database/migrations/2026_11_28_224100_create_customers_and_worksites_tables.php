<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('customer_code', 30)->unique();
            $table->enum('customer_type', ['individual', 'business'])->default('individual');
            $table->string('company_name', 180)->nullable();
            $table->text('billing_address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('company_name', 'customers_company_name_idx');
        });

        Schema::create('customer_worksites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('district_id')->constrained('districts')->restrictOnDelete();
            $table->foreignId('town_id')->constrained('towns')->restrictOnDelete();
            $table->string('site_code', 40)->unique();
            $table->string('site_name', 150);
            $table->string('address_line_1', 255);
            $table->string('address_line_2', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('access_instructions')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'customer_id'], 'customer_worksites_id_customer_unique');
            $table->index(['customer_id', 'is_active'], 'customer_worksites_customer_active_idx');
            $table->index(['district_id', 'town_id'], 'customer_worksites_geo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_worksites');
        Schema::dropIfExists('customers');
    }
};
