<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('primary_role_id')
                ->after('id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->string('phone', 20)
                ->nullable()
                ->unique()
                ->after('email');

            $table->string('avatar_path', 255)
                ->nullable()
                ->after('password');

            $table->boolean('is_active')
                ->default(true)
                ->after('avatar_path');

            $table->timestamp('deactivated_at')
                ->nullable()
                ->after('is_active');

            $table->string('deactivation_reason', 255)
                ->nullable()
                ->after('deactivated_at');

            $table->timestamp('last_login_at')
                ->nullable()
                ->after('deactivation_reason');

            $table->softDeletes();

            $table->index(['primary_role_id', 'is_active'], 'users_role_active_idx');
            $table->index('deleted_at', 'users_deleted_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_role_active_idx');
            $table->dropIndex('users_deleted_at_idx');
            $table->dropForeign(['primary_role_id']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'primary_role_id',
                'phone',
                'avatar_path',
                'is_active',
                'deactivated_at',
                'deactivation_reason',
                'last_login_at',
            ]);
        });
    }
};
