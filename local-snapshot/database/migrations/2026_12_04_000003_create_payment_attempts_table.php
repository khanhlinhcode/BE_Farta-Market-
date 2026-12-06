<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('merchant_reference', 100)->unique();
            $table->string('provider_transaction_id', 160)->nullable()->unique();
            $table->unsignedBigInteger('expected_amount');
            $table->unsignedBigInteger('received_amount')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->string('payload_hash', 64)->nullable();
            $table->string('provider_reference', 160)->nullable();
            $table->string('transfer_content', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['provider', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
