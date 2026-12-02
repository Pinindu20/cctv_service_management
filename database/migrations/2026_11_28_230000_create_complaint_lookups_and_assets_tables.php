<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('complaint_service_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('complaint_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->unsignedSmallInteger('estimated_duration_minutes')->default(60);
            $table->unsignedSmallInteger('default_sla_hours')->default(24);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['category_id', 'name'], 'complaint_service_types_cat_name_unique');
        });

        Schema::create('complaint_priorities', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('code', 20)->unique();
            $table->unsignedTinyInteger('severity_rank')->unique();
            $table->unsignedSmallInteger('sla_response_hours');
            $table->unsignedSmallInteger('sla_resolution_hours');
            $table->string('color_hex', 7)->default('#64748b');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('worksite_id')->constrained('customer_worksites')->restrictOnDelete();
            $table->string('asset_tag', 50)->unique();
            $table->string('asset_type', 80);
            $table->string('brand', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->string('location_label', 150)->nullable();
            $table->date('installed_at')->nullable();
            $table->date('warranty_expires_at')->nullable();
            $table->enum('status', ['active', 'faulty', 'under_repair', 'decommissioned'])->default('active');
            $table->json('specifications')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['worksite_id', 'status'], 'customer_assets_worksite_status_idx');
            $table->index('serial_number', 'customer_assets_serial_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_assets');
        Schema::dropIfExists('complaint_priorities');
        Schema::dropIfExists('complaint_service_types');
        Schema::dropIfExists('complaint_categories');
    }
};
