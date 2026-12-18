<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_activities', function (Blueprint $table) {
            $table->id();
            // Keep the original identifiers and names after either account is deleted.
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_name');
            $table->string('subject_email');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name');
            $table->string('actor_email')->nullable();
            $table->string('event', 20);
            $table->string('role_before', 20)->nullable();
            $table->string('role_after', 20)->nullable();
            $table->timestamp('created_at');
            $table->index(['event', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_activities');
    }
};
