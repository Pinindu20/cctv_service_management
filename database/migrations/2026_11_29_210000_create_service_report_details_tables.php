<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_visits', function (Blueprint $table): void {
            $table->json('progress_updates')->nullable()->after('notes');
        });

        Schema::table('service_reports', function (Blueprint $table): void {
            $table->text('problem_description')->nullable()->after('technician_name_snapshot');
            $table->text('problems_identified')->nullable()->after('work_performed');
            $table->text('replaced_equipment')->nullable()->after('problems_identified');
            $table->text('additional_notes')->nullable()->after('recommendations');
        });

        Schema::create('service_report_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_visit_id')->constrained('service_visits')->cascadeOnDelete();
            $table->foreignId('service_report_id')->nullable()->constrained('service_reports')->nullOnDelete();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->enum('photo_category', ['before', 'after', 'other'])->default('before');
            $table->string('disk', 30)->default('private');
            $table->string('file_path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('caption', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['service_visit_id', 'photo_category'], 'sr_attachments_visit_category_idx');
            $table->index(['service_report_id', 'photo_category'], 'sr_attachments_report_category_idx');
        });

        Schema::create('service_report_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_visit_id')->constrained('service_visits')->cascadeOnDelete();
            $table->foreignId('service_report_id')->nullable()->constrained('service_reports')->nullOnDelete();
            $table->string('material_name', 150);
            $table->string('part_code', 60)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 30)->default('pcs');
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index('service_visit_id', 'sr_materials_visit_idx');
            $table->index('service_report_id', 'sr_materials_report_idx');
        });

        Schema::table('complaint_feedback', function (Blueprint $table): void {
            $table->unsignedTinyInteger('service_quality_rating')->nullable()->after('technician_rating');
            $table->unsignedTinyInteger('punctuality_rating')->nullable()->after('service_quality_rating');
        });
    }

    public function down(): void
    {
        Schema::table('complaint_feedback', function (Blueprint $table): void {
            $table->dropColumn(['service_quality_rating', 'punctuality_rating']);
        });

        Schema::dropIfExists('service_report_materials');
        Schema::dropIfExists('service_report_attachments');

        Schema::table('service_reports', function (Blueprint $table): void {
            $table->dropColumn([
                'problem_description',
                'problems_identified',
                'replaced_equipment',
                'additional_notes',
            ]);
        });

        Schema::table('service_visits', function (Blueprint $table): void {
            $table->dropColumn('progress_updates');
        });
    }
};
