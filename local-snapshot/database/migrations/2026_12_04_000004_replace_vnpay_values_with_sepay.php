<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY payment_method VARCHAR(32) NOT NULL DEFAULT 'cod'");
        } elseif (DB::getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('payment_method', 32)->default('cod')->change();
            });
        }

        DB::table('orders')
            ->where('payment_method', 'vnpay')
            ->update(['payment_method' => 'sepay']);
    }

    public function down(): void
    {
        // Existing SePay records must not be relabeled as VNPay on rollback.
    }
};
