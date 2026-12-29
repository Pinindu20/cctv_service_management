<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banks', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('code', 30)->nullable()->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_id')->constrained('banks')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 30)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['bank_id', 'name'], 'branches_bank_name_unique');
            $table->index(['bank_id', 'is_active'], 'branches_bank_active_idx');
        });

        Schema::create('bank_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_detail_id')->nullable()->constrained('company_details')->cascadeOnDelete();
            $table->foreignId('bank_id')->constrained('banks')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('account_number', 60);
            $table->string('account_holder_name', 180);
            $table->boolean('is_default')->default(false)->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bank_id', 'account_number'], 'bank_details_bank_account_unique');
            $table->index(['company_detail_id', 'is_default'], 'bank_details_company_default_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_details');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('banks');
    }
};
