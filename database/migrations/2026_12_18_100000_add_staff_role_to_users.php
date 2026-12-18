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
            $table->string('staff_role', 20)->nullable();
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_staff_role_check CHECK (staff_role IS NULL OR (staff_role IN ('sales', 'warehouse', 'accounting') AND NOT is_admin))");
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('staff_role');
        });
    }
};
