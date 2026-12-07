<?php

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\SepayTransferIngest;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

// pendingSepayOrder() and postSepayWebhook() come from PaymentTransactionLogTest.php.
function sepayTransfer(Order $order, array $overrides = []): array
{
    return array_merge([
        'provider_transaction_id' => null,
        'sepay_uuid' => null,
        'account_number' => (string) config('services.sepay.account_number'),
        'amount' => 110000,
        'content' => $order->payment_reference,
        'code' => $order->payment_reference,
        'reference_code' => 'FT123',
        'bank_at' => now(),
    ], $overrides);
}

function ingestSepay(array $transfer): PaymentTransaction
{
    return app(SepayTransferIngest::class)->ingest($transfer);
}

const POLLED_UUID = '0f0f0f0f-0000-4000-8000-000000000001';

test('a replayed webhook attaches to the polled row', function () {
    $order = pendingSepayOrder();
    ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID]));

    postSepayWebhook(sepayWebhookPayload($order, ['referenceCode' => 'FT123']))->assertOk();

    expect(PaymentTransaction::sole())
        ->sepay_uuid->toBe(POLLED_UUID)
        ->provider_transaction_id->toBe('123456')
        ->outcome->toBe('matched')
        ->and($order->fresh()->payment_transaction_id)->toBe(POLLED_UUID);
});

test('a polled row attaches to the webhook row', function () {
    $order = pendingSepayOrder();
    postSepayWebhook(sepayWebhookPayload($order, ['referenceCode' => 'FT123']))->assertOk();

    ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID]));

    expect(PaymentTransaction::sole())->sepay_uuid->toBe(POLLED_UUID)->outcome->toBe('matched');
});

test('identical transfers without a reference stay separate', function () {
    $order = pendingSepayOrder();
    ingestSepay(sepayTransfer($order, ['provider_transaction_id' => '1', 'reference_code' => null]));
    ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID, 'reference_code' => null]));

    expect(PaymentTransaction::count())->toBe(2);
});

test('two possible twins open a review instead of guessing, even on replay', function () {
    $order = pendingSepayOrder();
    ingestSepay(sepayTransfer($order, ['provider_transaction_id' => '1', 'amount' => 5]));
    ingestSepay(sepayTransfer($order, ['provider_transaction_id' => '2', 'amount' => 5]));

    $first = ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID, 'amount' => 5]));
    $replay = ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID]));

    expect($first->attemptOutcome)->toBe('needs_review')
        ->and($replay->attemptOutcome)->toBe('needs_review')
        ->and(PaymentTransaction::count())->toBe(3)
        ->and($order->fresh()->payment_status)->toBe(Order::PAYMENT_STATUS_PENDING);
});

test('an on-time transfer discovered late confirms a still-pending order', function () {
    $order = pendingSepayOrder();
    $paidAt = now()->addMinutes(5);
    $this->travel(2)->hours();

    ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID, 'bank_at' => $paidAt]));

    expect($order->fresh())->payment_status->toBe(Order::PAYMENT_STATUS_PAID)->status->toBe(Order::STATUS_CONFIRMED);
});

test('a transfer after cancellation is order_not_payable', function () {
    $order = pendingSepayOrder();
    $order->forceFill(['status' => Order::STATUS_CANCELLED])->save();

    $record = ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID]));

    expect($record->outcome)->toBe('order_not_payable')
        ->and($order->fresh()->status)->toBe(Order::STATUS_CANCELLED);
});

test('a poller overtaken by the webhook does not reopen money already applied', function () {
    $order = pendingSepayOrder();
    $overtaken = false;
    // Deliver the webhook after the poller has stored its row and before it applies it.
    Event::listen(TransactionBeginning::class, function () use ($order, &$overtaken) {
        if (! $overtaken) {
            $overtaken = true;
            ingestSepay(sepayTransfer($order, ['provider_transaction_id' => '123456']));
        }
    });

    ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID]));

    expect($overtaken)->toBeTrue()
        ->and(PaymentTransaction::sole())->outcome->toBe('matched')->needs_review->toBeFalse();
});

test('the same memo from the other channel under another reference is flagged, not judged again', function () {
    $order = pendingSepayOrder();
    ingestSepay(sepayTransfer($order, ['provider_transaction_id' => '1', 'amount' => 5, 'reference_code' => null]));

    $polled = ingestSepay(sepayTransfer($order, ['sepay_uuid' => POLLED_UUID, 'amount' => 5, 'reference_code' => 'FT9']));

    expect($polled->outcome)->toBe('needs_review');
});
