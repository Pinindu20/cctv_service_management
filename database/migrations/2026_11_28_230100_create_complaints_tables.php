<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table): void {
            $table->id();
            $table->string('complaint_number', 30)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('worksite_id')->constrained('customer_worksites')->restrictOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('customer_assets')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('complaint_categories')->restrictOnDelete();
            $table->foreignId('service_type_id')->constrained('complaint_service_types')->restrictOnDelete();
            $table->foreignId('priority_id')->constrained('complaint_priorities')->restrictOnDelete();
            $table->foreignId('reported_by_user_id')->constrained('users')->restrictOnDelete();
            $table->enum('source_channel', ['web_portal', 'flutter_app', 'phone', 'email', 'walk_in'])->default('web_portal');
            $table->string('title', 200);
            $table->text('description');
            $table->string('current_status', 40)->default('submitted');
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign(['worksite_id', 'customer_id'], 'fk_complaints_worksite_customer')
                ->references(['id', 'customer_id'])
                ->on('customer_worksites')
                ->restrictOnDelete();

            $table->index(['current_status', 'priority_id', 'sla_due_at'], 'complaints_status_prio_sla_idx');
            $table->index(['customer_id', 'current_status'], 'complaints_customer_status_idx');
            $table->index(['worksite_id', 'current_status'], 'complaints_worksite_status_idx');
            $table->index('created_at', 'complaints_created_at_idx');
        });

        Schema::create('complaint_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('technicians')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('active_complaint_id')
                ->storedAs('CASE WHEN is_active = 1 THEN complaint_id ELSE NULL END')
                ->nullable()
                ->unique('complaint_assignments_active_unique');
            $table->timestamp('assigned_at');
            $table->timestamp('unassigned_at')->nullable();
            $table->string('unassignment_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['technician_id', 'is_active'], 'complaint_assignments_tech_active_idx');
            $table->index(['complaint_id', 'assigned_at'], 'complaint_assignments_complaint_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_assignments');
        Schema::dropIfExists('complaints');
    }
};
