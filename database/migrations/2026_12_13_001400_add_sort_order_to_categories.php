<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->bigInteger('sort_order')->default(0);
            $table->index(['parent_id', 'sort_order', 'id']);
        });

        DB::statement('UPDATE categories SET sort_order = id WHERE parent_id IS NULL');
        DB::statement('UPDATE categories SET sort_order = position.rank FROM (
            SELECT id, row_number() OVER (PARTITION BY parent_id ORDER BY name, id) AS rank
            FROM categories WHERE parent_id IS NOT NULL
        ) AS position WHERE categories.id = position.id');
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['parent_id', 'sort_order', 'id']);
            $table->dropColumn('sort_order');
        });
    }
};
