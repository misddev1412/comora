<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->uuid('legacy_id')->nullable()->unique();
            $table->text('description_html')->nullable();
            $table->string('summary', 500)->nullable();
            $table->jsonb('gallery')->nullable();
            $table->integer('stock_quantity')->nullable();
            $table->bigInteger('compare_at_price_vnd')->nullable();
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_valid_catalog_values CHECK (stock_quantity >= 0 AND compare_at_price_vnd >= 0)');

        Schema::table('brands', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->string('logo_url', 2048)->nullable();
            $table->string('website', 2048)->nullable();
            $table->boolean('is_partner')->default(false);
        });

        Schema::table('quote_requests', function (Blueprint $table) {
            $table->uuid('legacy_id')->nullable()->unique();
            $table->string('subject')->nullable();
            $table->string('phone', 50)->change();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->uuid('legacy_id')->nullable()->unique();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary')->nullable();
            $table->text('body');
            $table->string('image_path', 2048)->nullable();
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->dropUnique(['legacy_id']);
            $table->dropColumn(['legacy_id', 'subject']);
            $table->string('phone', 32)->change();
        });
        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn(['description', 'logo_url', 'website', 'is_partner']);
        });
        DB::statement('ALTER TABLE products DROP CONSTRAINT products_valid_catalog_values');
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['legacy_id']);
            $table->dropColumn(['legacy_id', 'description_html', 'summary', 'gallery', 'stock_quantity', 'compare_at_price_vnd', 'seo_title', 'seo_description']);
        });
    }
};
