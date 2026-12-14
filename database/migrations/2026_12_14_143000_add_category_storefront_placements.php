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
            $table->boolean('show_on_home')->default(false);
            $table->boolean('show_in_sidebar')->default(true);
        });

        DB::table('categories')->whereIn('slug', ['dong-co', 'dien-xe-nang'])->update(['show_on_home' => true]);
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn(['show_on_home', 'show_in_sidebar']));
    }
};
