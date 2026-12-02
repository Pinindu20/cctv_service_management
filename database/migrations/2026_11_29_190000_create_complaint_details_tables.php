<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->boolean('is_open_for_acceptance')->default(false)->after('current_status');
            $table->timestamp('completed_at')->nullable()->after('resolved_at');
            $table->timestamp('reopened_at')->nullable()->after('completed_at');
            $table->text('cancellation_reason')->nullable()->after('cancelled_at');
            $table->foreignId('cancelled_by_user_id')
                ->nullable()
                ->after('cancellation_reason')
                ->constrained('users')
                ->nullOnDelete();

            $table->index(['is_open_for_acceptance', 'current_status'], 'complaints_open_accept_status_idx');
        });

        Schema::create('complaint_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('disk', 30)->default('private');
            $table->string('file_path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('attachment_type', 20)->default('image');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['complaint_id', 'created_at'], 'complaint_attachments_complaint_idx');
        });

        Schema::create('complaint_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['complaint_id', 'created_at'], 'complaint_status_histories_complaint_idx');
        });

        Schema::create('complaint_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['complaint_id', 'is_internal', 'created_at'], 'complaint_comments_visibility_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_comments');
        Schema::dropIfExists('complaint_status_histories');
        Schema::dropIfExists('complaint_attachments');

        Schema::table('complaints', function (Blueprint $table): void {
            $table->dropIndex('complaints_open_accept_status_idx');
            $table->dropConstrainedForeignId('cancelled_by_user_id');
            $table->dropColumn([
                'is_open_for_acceptance',
                'completed_at',
                'reopened_at',
                'cancellation_reason',
            ]);
        });
    }
};
