<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_payment_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('type', 16);
            $table->decimal('amount_vnd', 15, 2);
            $table->string('method', 20)->nullable();
            $table->string('reference', 120)->nullable();
            $table->timestamp('created_at');
            $table->index(['order_id', 'id']);
            $table->index('actor_id');
        });

        DB::statement("ALTER TABLE order_payment_entries ADD CONSTRAINT order_payment_entries_valid CHECK (
            amount_vnd > 0 AND (
                (type = 'opening' AND method IS NULL AND reference IS NULL)
                OR (type IN ('receipt', 'refund') AND method IS NOT NULL AND method IN ('cash', 'bank_transfer', 'card', 'cod', 'other')
                    AND reference IS NOT NULL AND length(trim(reference)) > 0)
            )
        )");
        DB::statement("CREATE UNIQUE INDEX order_payment_entries_opening_unique ON order_payment_entries (order_id) WHERE type = 'opening'");
        DB::statement('CREATE UNIQUE INDEX order_payment_entries_reference_unique ON order_payment_entries (order_id, type, method, lower(reference)) WHERE reference IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payment_entries');
    }
};
