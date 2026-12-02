<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('complaint_id')->unique()->constrained('complaints')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->unsignedTinyInteger('technician_rating')->nullable();
            $table->text('comments')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->index(['customer_id', 'submitted_at'], 'complaint_feedback_customer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_feedback');
    }
};
