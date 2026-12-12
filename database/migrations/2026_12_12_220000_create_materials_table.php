<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('part_code', 60)->nullable()->index();
            $table->string('default_unit', 30)->default('pcs');
            $table->decimal('default_unit_cost', 10, 2)->nullable();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('service_report_materials', function (Blueprint $table): void {
            $table->foreignId('material_id')
                ->nullable()
                ->after('service_report_id')
                ->constrained('materials')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_report_materials', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('material_id');
        });

        Schema::dropIfExists('materials');
    }
};
