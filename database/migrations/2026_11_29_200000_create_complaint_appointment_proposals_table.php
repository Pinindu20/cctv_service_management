<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_appointment_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->restrictOnDelete();
            $table->foreignId('proposed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_visit_id')->nullable()->constrained('service_visits')->nullOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->boolean('is_admin_intervention')->default(false);
            $table->date('appointment_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamp('proposed_start_at');
            $table->timestamp('proposed_end_at');
            $table->unsignedSmallInteger('estimated_duration_minutes');
            $table->text('work_plan');
            $table->text('additional_notes')->nullable();
            $table->string('status', 40)->default('pending_customer_approval');
            $table->foreignId('responded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->unique(['complaint_id', 'attempt_number'], 'proposals_complaint_attempt_unique');
            $table->index(['technician_id', 'status', 'proposed_start_at'], 'proposals_tech_status_start_idx');
            $table->index(['complaint_id', 'status'], 'proposals_complaint_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_appointment_proposals');
    }
};
