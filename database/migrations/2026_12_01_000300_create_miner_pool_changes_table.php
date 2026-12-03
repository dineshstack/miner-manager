<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('miner_pool_changes', function (Blueprint $table) {
            $table->id();

            // No foreign keys on purpose: audit rows must outlive the miner and the
            // user they describe, and must never be changed by a cascade.
            $table->ulid('miner_id');
            $table->unsignedBigInteger('user_id')->nullable();

            $table->string('old_pool_url', 255)->nullable();
            $table->string('new_pool_url', 255);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['miner_id', 'created_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('miner_pool_changes');
    }
};
