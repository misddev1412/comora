<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_home_layouts', function (Blueprint $table) {
            $table->string('theme')->primary();
            $table->uuid('revision');
            $table->jsonb('layout');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_home_layouts');
    }
};
