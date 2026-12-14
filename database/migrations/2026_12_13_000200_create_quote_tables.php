<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('reference')->unique();
            $table->string('customer_name');
            $table->string('phone', 32);
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('topic', 30);
            $table->text('message')->nullable();
            $table->string('status', 20)->default('new');
            $table->index(['status', 'created_at']);
            $table->timestamps();
        });

        Schema::create('quote_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('sku')->nullable();
            $table->integer('quantity');
            $table->bigInteger('price_vnd')->nullable();
            $table->index('quote_request_id');
            $table->index('product_id');
        });

        DB::statement("ALTER TABLE quote_requests ADD CONSTRAINT quote_requests_valid_status CHECK (status IN ('new', 'contacted', 'closed'))");
        DB::statement('ALTER TABLE quote_request_items ADD CONSTRAINT quote_items_valid_values CHECK (quantity > 0 AND (price_vnd IS NULL OR price_vnd >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_request_items');
        Schema::dropIfExists('quote_requests');
    }
};
