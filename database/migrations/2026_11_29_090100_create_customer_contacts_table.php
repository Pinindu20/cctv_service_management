<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('worksite_id')->constrained('customer_worksites')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('designation', 100)->nullable();
            $table->string('phone', 20);
            $table->string('alternate_phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['worksite_id', 'is_primary'], 'customer_contacts_worksite_primary_idx');
            $table->index('phone', 'customer_contacts_phone_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
    }
};
