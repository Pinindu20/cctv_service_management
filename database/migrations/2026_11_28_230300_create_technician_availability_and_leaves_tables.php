<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technician_availabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_working_day')->default(true);
            $table->timestamps();

            $table->unique(['technician_id', 'day_of_week'], 'tech_avail_tech_day_unique');
        });

        Schema::create('technician_leaves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->enum('leave_type', ['annual', 'sick', 'casual', 'emergency', 'training']);
            $table->date('start_date');
            $table->date('end_date');
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->text('reason')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['technician_id', 'status', 'start_date', 'end_date'], 'tech_leaves_status_dates_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_leaves');
        Schema::dropIfExists('technician_availabilities');
    }
};
