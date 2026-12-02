<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token', 512)->unique();
            $table->enum('platform', ['android', 'ios', 'web'])->default('android');
            $table->string('device_id', 120)->nullable();
            $table->string('device_name', 120)->nullable();
            $table->string('app_version', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->string('invalidation_reason', 120)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active'], 'device_tokens_user_active_idx');
            $table->index(['user_id', 'device_id'], 'device_tokens_user_device_idx');
        });

        Schema::create('notification_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('dedup_key', 191);
            $table->string('event_type', 80);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'dedup_key'], 'notification_dispatches_user_dedup_unique');
        });

        Schema::table('complaints', function (Blueprint $table): void {
            $table->timestamp('sla_breached_notified_at')->nullable()->after('sla_due_at');
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->dropColumn('sla_breached_notified_at');
        });

        Schema::dropIfExists('notification_dispatches');
        Schema::dropIfExists('device_tokens');
    }
};
