<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_worksites', function (Blueprint $table): void {
            $table->string('contact_number', 20)->nullable()->after('address_line_2');
            $table->string('google_maps_link', 500)->nullable()->after('longitude');
            $table->text('description')->nullable()->after('google_maps_link');
        });
    }

    public function down(): void
    {
        Schema::table('customer_worksites', function (Blueprint $table): void {
            $table->dropColumn(['contact_number', 'google_maps_link', 'description']);
        });
    }
};
