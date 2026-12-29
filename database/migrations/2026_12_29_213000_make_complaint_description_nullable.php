<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table): void {
            $table->text('description')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('complaints')->whereNull('description')->update(['description' => '']);

        Schema::table('complaints', function (Blueprint $table): void {
            $table->text('description')->nullable(false)->change();
        });
    }
};
