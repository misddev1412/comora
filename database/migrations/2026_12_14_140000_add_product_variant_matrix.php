<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->jsonb('variant_axes')->nullable();
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->jsonb('option_values')->nullable();
            $table->string('combination_key', 64)->nullable();
            $table->unique(['product_id', 'combination_key']);
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'combination_key']);
            $table->dropColumn(['option_values', 'combination_key']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('variant_axes');
        });
    }
};
