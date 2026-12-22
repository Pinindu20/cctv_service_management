<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_service_types', function (Blueprint $table): void {
            $table->unsignedSmallInteger('estimated_duration_minutes')->nullable()->default(null)->change();
            $table->unsignedSmallInteger('default_sla_hours')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('complaint_service_types')
            ->whereNull('estimated_duration_minutes')
            ->update(['estimated_duration_minutes' => 60]);

        DB::table('complaint_service_types')
            ->whereNull('default_sla_hours')
            ->update(['default_sla_hours' => 24]);

        Schema::table('complaint_service_types', function (Blueprint $table): void {
            $table->unsignedSmallInteger('estimated_duration_minutes')->nullable(false)->default(60)->change();
            $table->unsignedSmallInteger('default_sla_hours')->nullable(false)->default(24)->change();
        });
    }
};
