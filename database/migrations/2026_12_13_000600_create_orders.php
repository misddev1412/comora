<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('legacy_id')->nullable()->unique();
            $table->string('number', 100)->unique();
            $table->string('customer_name');
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('shipping_address')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('payment_status', 20)->default('pending');
            $table->decimal('subtotal_vnd', 15, 2);
            $table->decimal('discount_vnd', 15, 2)->default(0);
            $table->decimal('shipping_vnd', 15, 2)->default(0);
            $table->decimal('tax_vnd', 15, 2)->default(0);
            $table->decimal('total_vnd', 15, 2);
            $table->decimal('paid_vnd', 15, 2)->default(0);
            $table->timestamp('ordered_at')->index();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('sku')->nullable();
            $table->integer('quantity');
            $table->index('order_id');
            $table->index('product_id');
            $table->decimal('unit_price_vnd', 15, 2);
            $table->decimal('total_vnd', 15, 2);
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_nonnegative_amounts CHECK (subtotal_vnd >= 0 AND discount_vnd >= 0 AND shipping_vnd >= 0 AND tax_vnd >= 0 AND total_vnd >= 0 AND paid_vnd >= 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_valid_values CHECK (quantity > 0 AND unit_price_vnd >= 0 AND total_vnd >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
