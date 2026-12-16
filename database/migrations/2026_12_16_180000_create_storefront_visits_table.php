<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_visits', function (Blueprint $table) {
            $table->date('day');
            $table->char('visitor_hash', 64);
            $table->primary(['day', 'visitor_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_visits');
    }
};
