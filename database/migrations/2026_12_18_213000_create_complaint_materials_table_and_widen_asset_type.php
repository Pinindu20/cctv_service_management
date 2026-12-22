<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_assets', function (Blueprint $table): void {
            $table->string('asset_type', 150)->change();
        });

        Schema::create('complaint_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->foreignId('service_visit_id')->nullable()->constrained('service_visits')->cascadeOnDelete();
            $table->foreignId('service_report_id')->nullable()->constrained('service_reports')->nullOnDelete();
            $table->foreignId('service_report_material_id')->nullable()->constrained('service_report_materials')->cascadeOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->string('material_name', 150);
            $table->string('part_code', 60)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 30)->default('pcs');
            $table->decimal('unit_cost', 10, 2);
            $table->decimal('total_cost', 12, 2);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('complaint_id', 'cm_complaint_idx');
            $table->index('service_visit_id', 'cm_visit_idx');
            $table->index('material_id', 'cm_material_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_materials');

        Schema::table('customer_assets', function (Blueprint $table): void {
            $table->string('asset_type', 80)->change();
        });
    }
};
