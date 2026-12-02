<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technician_service_areas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->foreignId('district_id')->constrained('districts')->restrictOnDelete();
            $table->foreignId('town_id')->nullable()->constrained('towns')->restrictOnDelete();
            $table->boolean('is_primary_area')->default(false);
            $table->timestamps();

            $table->index(['district_id', 'town_id'], 'tech_service_areas_geo_idx');
            $table->index(['technician_id', 'district_id'], 'tech_service_areas_tech_dist_idx');
        });

        Schema::create('technician_special_availabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->date('date');
            $table->boolean('is_available')->default(true);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['technician_id', 'date'], 'tech_special_avail_tech_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_special_availabilities');
        Schema::dropIfExists('technician_service_areas');
    }
};
