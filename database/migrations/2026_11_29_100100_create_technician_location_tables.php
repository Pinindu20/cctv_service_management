<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technician_location_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->constrained('technicians')->restrictOnDelete();
            $table->foreignId('service_visit_id')->nullable()->constrained('service_visits')->restrictOnDelete();
            $table->enum('session_type', ['shift', 'en_route', 'on_site'])->default('shift');
            $table->enum('status', ['active', 'paused', 'ended', 'expired'])->default('active');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->decimal('start_latitude', 10, 7)->nullable();
            $table->decimal('start_longitude', 10, 7)->nullable();
            $table->decimal('end_latitude', 10, 7)->nullable();
            $table->decimal('end_longitude', 10, 7)->nullable();
            $table->string('device_platform', 30)->nullable();
            $table->string('app_version', 30)->nullable();
            $table->timestamps();

            $table->unique(['id', 'technician_id'], 'tech_loc_sessions_id_tech_unique');
            $table->index(['technician_id', 'status', 'started_at'], 'tech_loc_sessions_tech_status_idx');
        });

        Schema::create('technician_location_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('location_session_id')->constrained('technician_location_sessions')->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->restrictOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->decimal('speed_mps', 6, 2)->nullable();
            $table->decimal('heading_deg', 5, 2)->nullable();
            $table->decimal('altitude_m', 7, 2)->nullable();
            $table->unsignedTinyInteger('battery_percentage')->nullable();
            $table->boolean('is_mocked')->default(false);
            $table->timestamp('recorded_at');
            $table->timestamp('created_at');

            $table->foreign(['location_session_id', 'technician_id'], 'fk_loc_updates_session_tech')
                ->references(['id', 'technician_id'])
                ->on('technician_location_sessions')
                ->cascadeOnDelete();

            $table->index(['location_session_id', 'recorded_at'], 'tech_loc_updates_session_rec_idx');
            $table->index(['technician_id', 'recorded_at'], 'tech_loc_updates_tech_rec_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_location_updates');
        Schema::dropIfExists('technician_location_sessions');
    }
};
