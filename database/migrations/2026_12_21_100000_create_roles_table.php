<?php

use App\Admin\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 20)->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->jsonb('permissions')->default('[]');
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        foreach (Permissions::SYSTEM_ROLES as $key => $role) {
            DB::table('roles')->insert([
                'key' => $key,
                'name' => $role['name'],
                'permissions' => json_encode($role['permissions']),
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::statement('ALTER TABLE users DROP CONSTRAINT users_staff_role_check');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_staff_role_check CHECK (staff_role IS NULL OR NOT is_admin)');

        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('staff_role')->references('key')->on('roles')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['staff_role']);
        });

        DB::table('users')->whereNotIn('staff_role', array_keys(Permissions::SYSTEM_ROLES))->update(['staff_role' => null]);
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_staff_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_staff_role_check CHECK (staff_role IS NULL OR (staff_role IN ('sales', 'warehouse', 'accounting') AND NOT is_admin))");

        Schema::dropIfExists('roles');
    }
};
