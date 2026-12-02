<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_visits', function (Blueprint $table): void {
            $table->id();
            $table->string('visit_number', 30)->unique();
            $table->enum('visit_type', ['complaint', 'preventive_maintenance', 'installation', 'follow_up'])->default('complaint');
            $table->foreignId('complaint_id')->nullable()->constrained('complaints')->restrictOnDelete();
            $table->foreignId('worksite_id')->constrained('customer_worksites')->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->restrictOnDelete();
            $table->foreignId('scheduled_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('scheduled_start_at');
            $table->timestamp('scheduled_end_at');
            $table->enum('status', [
                'scheduled',
                'en_route',
                'arrived',
                'in_progress',
                'completed',
                'incomplete',
                'cancelled',
                'no_show',
            ])->default('scheduled');
            $table->timestamp('en_route_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 10, 7)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['technician_id', 'status', 'scheduled_start_at'], 'service_visits_tech_status_start_idx');
            $table->index(['complaint_id', 'status'], 'service_visits_complaint_status_idx');
            $table->index(['worksite_id', 'scheduled_start_at'], 'service_visits_worksite_start_idx');
        });

        Schema::create('service_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('report_number', 30)->unique();
            $table->foreignId('service_visit_id')->unique()->constrained('service_visits')->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->restrictOnDelete();
            $table->string('technician_name_snapshot', 150);
            $table->text('diagnosis')->nullable();
            $table->text('work_performed');
            $table->text('recommendations')->nullable();
            $table->enum('resolution_outcome', ['resolved', 'partially_resolved', 'parts_required', 'escalated', 'unresolvable']);
            $table->boolean('requires_follow_up')->default(false);
            $table->string('customer_representative_name', 150)->nullable();
            $table->string('customer_representative_phone', 20)->nullable();
            $table->string('customer_signature_path', 500)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['technician_id', 'submitted_at'], 'service_reports_tech_submitted_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_reports');
        Schema::dropIfExists('service_visits');
    }
};
