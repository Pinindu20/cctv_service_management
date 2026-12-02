<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technician_location_sessions', function (Blueprint $table): void {
            $table->foreignId('complaint_id')
                ->nullable()
                ->after('service_visit_id')
                ->constrained('complaints')
                ->nullOnDelete();
            $table->timestamp('expires_at')->nullable()->after('ended_at');
            $table->timestamp('last_ping_at')->nullable()->after('expires_at');

            $table->index(['complaint_id', 'status'], 'tech_loc_sessions_complaint_status_idx');
            $table->index(['status', 'expires_at'], 'tech_loc_sessions_status_exp_idx');
        });
    }

    public function down(): void
    {
        Schema::table('technician_location_sessions', function (Blueprint $table): void {
            $table->dropIndex('tech_loc_sessions_complaint_status_idx');
            $table->dropIndex('tech_loc_sessions_status_exp_idx');
            $table->dropConstrainedForeignId('complaint_id');
            $table->dropColumn(['expires_at', 'last_ping_at']);
        });
    }
};
