<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            // A polled row has no webhook id, only the API's UUID.
            $table->string('provider_transaction_id', 40)->nullable()->change();
            $table->string('sepay_uuid', 36)->nullable()->unique();
            $table->string('reference_code', 100)->nullable();
            $table->timestamp('bank_at')->nullable();
            $table->index(['account_number', 'amount', 'reference_code'], 'payment_transactions_match_index');
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropIndex('payment_transactions_match_index');
            $table->dropUnique(['sepay_uuid']);
            $table->dropColumn(['sepay_uuid', 'reference_code', 'bank_at']);
        });
    }
};
