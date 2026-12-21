<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Filament's app (TOTP) multi-factor authentication; both are stored encrypted.
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            // Sessions that signed in before this moment are ended on their next request.
            $table->timestamp('sessions_invalidated_at')->nullable();
        });

        Schema::table('account_activities', function (Blueprint $table): void {
            // 'user' rows describe an account, 'role' rows describe a role (subject_* holds its name).
            $table->string('subject_type', 10)->default('user');
            // Failed sign-ins may name an email that matches no account.
            $table->unsignedBigInteger('subject_id')->nullable()->change();
            $table->string('subject_name')->nullable()->change();
            $table->string('subject_email')->nullable()->change();
            // Role names as they were when the row was written, so deleted roles stay readable.
            $table->string('role_before_name', 100)->nullable();
            $table->string('role_after_name', 100)->nullable();
            $table->jsonb('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->index('created_at');
            $table->index(['subject_id', 'id']);
        });

        foreach (['before', 'after'] as $side) {
            DB::statement("UPDATE account_activities SET role_{$side}_name = roles.name FROM roles WHERE roles.key = account_activities.role_{$side}");
        }
    }

    public function down(): void
    {
        Schema::table('account_activities', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['subject_id', 'id']);
            $table->dropColumn(['subject_type', 'role_before_name', 'role_after_name', 'details', 'ip_address']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes', 'sessions_invalidated_at']);
        });
    }
};
