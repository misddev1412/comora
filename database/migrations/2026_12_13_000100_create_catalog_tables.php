<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->index('parent_id');
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('forklift_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->restrictOnDelete();
            $table->string('code');
            $table->unique(['brand_id', 'code']);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku')->nullable()->unique();
            $table->text('description')->nullable();
            $table->jsonb('specifications')->nullable();
            $table->string('image_path', 2048)->nullable();
            $table->bigInteger('price_vnd')->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->index(['category_id', 'is_published', 'id']);
            $table->index('brand_id');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_nonnegative_price CHECK (price_vnd >= 0)');

        Schema::create('forklift_model_product', function (Blueprint $table) {
            $table->foreignId('forklift_model_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['forklift_model_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forklift_model_product');
        Schema::dropIfExists('products');
        Schema::dropIfExists('forklift_models');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
