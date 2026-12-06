<?php

use App\Models\Order;
use App\Models\PaymentAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makePaymentAttemptOrder(): Order
{
    return Order::create([
        'fullname' => 'Test Customer',
        'address' => '123 Test Street',
        'phone' => '0900000000',
        'email' => 'payment@example.test',
        'status' => Order::STATUS_PENDING,
        'payment_method' => Order::PAYMENT_METHOD_SEPAY,
        'payment_status' => Order::PAYMENT_STATUS_PENDING,
        'idempotency_key' => Str::uuid()->toString(),
    ]);
}

it('creates a pending Sepay payment attempt with a fifteen minute expiry', function () {
    $order = makePaymentAttemptOrder();

    $expiresAt = now()->addMinutes(15);
    $attempt = PaymentAttempt::create([
        'order_id' => $order->id,
        'provider' => PaymentAttempt::PROVIDER_SEPAY,
        'merchant_reference' => 'FM-'.$order->id.'-ABC123',
        'expected_amount' => 110000,
        'status' => PaymentAttempt::STATUS_PENDING,
        'expires_at' => $expiresAt,
    ]);

    expect($attempt->provider)->toBe(PaymentAttempt::PROVIDER_SEPAY)
        ->and($attempt->status)->toBe(PaymentAttempt::STATUS_PENDING)
        ->and($attempt->expected_amount)->toBe(110000)
        ->and($attempt->expires_at->equalTo($expiresAt))->toBeTrue();
});

it('enforces unique merchant references and provider transaction ids', function () {
    $firstOrder = makePaymentAttemptOrder();
    $secondOrder = makePaymentAttemptOrder();
    PaymentAttempt::create([
        'order_id' => $firstOrder->id,
        'provider' => PaymentAttempt::PROVIDER_SEPAY,
        'merchant_reference' => 'FM-UNIQUE-1',
        'provider_transaction_id' => 'SEPAY-TXN-1',
        'expected_amount' => 100000,
        'status' => PaymentAttempt::STATUS_PENDING,
        'expires_at' => now()->addMinutes(15),
    ]);

    expect(fn () => PaymentAttempt::create([
        'order_id' => $secondOrder->id,
        'provider' => PaymentAttempt::PROVIDER_SEPAY,
        'merchant_reference' => 'FM-UNIQUE-1',
        'expected_amount' => 100000,
        'status' => PaymentAttempt::STATUS_PENDING,
        'expires_at' => now()->addMinutes(15),
    ]))->toThrow(\Illuminate\Database\QueryException::class);

    expect(fn () => PaymentAttempt::create([
        'order_id' => $secondOrder->id,
        'provider' => PaymentAttempt::PROVIDER_SEPAY,
        'merchant_reference' => 'FM-UNIQUE-2',
        'provider_transaction_id' => 'SEPAY-TXN-1',
        'expected_amount' => 100000,
        'status' => PaymentAttempt::STATUS_PENDING,
        'expires_at' => now()->addMinutes(15),
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

it('uses Sepay rather than the removed Vnpay payment method', function () {
    expect(Order::PAYMENT_METHOD_SEPAY)->toBe('sepay')
        ->and(defined(Order::class.'::PAYMENT_METHOD_VNPAY'))->toBeFalse();

    expect(DB::table('orders')->where('payment_method', 'vnpay')->count())->toBe(0);
});
