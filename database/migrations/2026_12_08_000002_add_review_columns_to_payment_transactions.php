<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->boolean('needs_review')->default(false)->index();
            $table->string('resolution', 20)->nullable();
            $table->string('resolution_note', 1000)->nullable();
            $table->unsignedBigInteger('refund_amount')->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
        });

        // Transfers rejected, or left half processed, before the queue existed still need a person.
        DB::table('payment_transactions')->where('outcome', '!=', 'matched')->update(['needs_review' => true]);
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropIndex(['needs_review']);
            $table->dropColumn(['needs_review', 'resolution', 'resolution_note', 'refund_amount', 'refund_reference', 'resolved_at']);
        });
    }
};
