<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_themes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->jsonb('settings');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX admin_themes_single_active ON admin_themes (is_active) WHERE is_active');
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_themes');
    }
};
