<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_themes', function (Blueprint $table) {
            $table->jsonb('published_settings')->nullable();
        });

        DB::table('admin_themes')->where('is_active', true)->update([
            'published_settings' => DB::raw("settings || jsonb_build_object('name', name)"),
        ]);
    }

    public function down(): void
    {
        Schema::table('admin_themes', function (Blueprint $table) {
            $table->dropColumn('published_settings');
        });
    }
};
