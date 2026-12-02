<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technicians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('position_id')->constrained('technician_positions')->restrictOnDelete();
            $table->foreignId('district_id')->constrained('districts')->restrictOnDelete();
            $table->foreignId('town_id')->constrained('towns')->restrictOnDelete();
            $table->string('employee_code', 30)->unique();
            $table->string('nic', 20)->unique();
            $table->text('address');
            $table->string('registration_number', 60)->nullable();
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->enum('duty_status', ['off_duty', 'available', 'busy', 'on_break'])->default('off_duty');
            $table->boolean('is_available_for_dispatch')->default(true);
            $table->decimal('last_latitude', 10, 7)->nullable();
            $table->decimal('last_longitude', 10, 7)->nullable();
            $table->decimal('last_location_accuracy_m', 8, 2)->nullable();
            $table->timestamp('last_location_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['approval_status', 'duty_status', 'is_available_for_dispatch'], 'technicians_dispatch_status_idx');
            $table->index(['district_id', 'town_id'], 'technicians_geo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technicians');
    }
};
