<?php

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

// Helpers (createPaymentProduct, paymentPayload, sepay*) come from PaymentTest.php.
function pendingSepayOrder(): Order
{
    configureSepayTest();
    Queue::fake();
    Sanctum::actingAs(User::factory()->customer()->create());
    test()->withHeader('X-Idempotency-Key', 'sepay-log-test-0001')
        ->postJson('/api/payment/create', paymentPayload(createPaymentProduct()))
        ->assertCreated();

    return Order::sole();
}

function postSepayWebhook(array $payload)
{
    $body = json_encode($payload);

    return test()->call('POST', '/api/payment/sepay/webhook', [], [], [], sepayWebhookServer($body), $body);
}

test('a matched transfer is recorded against its order', function () {
    $order = pendingSepayOrder();

    postSepayWebhook(sepayWebhookPayload($order))->assertOk();

    expect(PaymentTransaction::sole())
        ->provider_transaction_id->toBe('123456')
        ->order_id->toBe($order->id)
        ->amount->toBe(110000)
        ->outcome->toBe('matched');
});

test('a rejected transfer is recorded and logged with its reason', function (array $overrides, int $status, string $outcome, bool $linked) {
    $order = pendingSepayOrder();
    Log::spy();

    postSepayWebhook(sepayWebhookPayload($order, $overrides))->assertStatus($status);

    expect(PaymentTransaction::sole())
        ->outcome->toBe($outcome)
        ->order_id->toBe($linked ? $order->id : null)
        ->and($order->fresh()->payment_status)->toBe(Order::PAYMENT_STATUS_PENDING);
    Log::shouldHaveReceived('warning')->once();
})->with([
    'underpaid' => [['transferAmount' => 100000], 422, 'amount_mismatch', true],
    'overpaid' => [['transferAmount' => 120000], 422, 'amount_mismatch', true],
    'wrong memo' => [['code' => null, 'content' => 'chuyen tien'], 404, 'order_not_found', false],
    'empty memo' => [['code' => null, 'content' => ''], 404, 'order_not_found', false],
    'wrong account' => [['accountNumber' => '999'], 422, 'wrong_account', false],
]);

test('a transfer arriving after expiry is recorded', function () {
    $order = pendingSepayOrder();
    $this->travel(31)->minutes();

    postSepayWebhook(sepayWebhookPayload($order))->assertStatus(409);

    expect(PaymentTransaction::sole())->outcome->toBe('order_not_payable')->order_id->toBe($order->id);
});

test('a second transfer for a paid order is recorded separately', function () {
    $order = pendingSepayOrder();
    postSepayWebhook(sepayWebhookPayload($order))->assertOk();

    postSepayWebhook(sepayWebhookPayload($order, ['id' => 999]))->assertStatus(409);

    expect(PaymentTransaction::orderBy('id')->pluck('outcome', 'provider_transaction_id')->all())
        ->toBe([123456 => 'matched', 999 => 'order_not_payable']);
});

test('retries update one row and never downgrade a matched transfer', function () {
    $order = pendingSepayOrder();
    postSepayWebhook(sepayWebhookPayload($order))->assertOk();
    postSepayWebhook(sepayWebhookPayload($order))->assertOk();
    postSepayWebhook(sepayWebhookPayload($order, ['code' => null, 'content' => 'x']))->assertStatus(404);

    expect(PaymentTransaction::sole())->outcome->toBe('matched')->order_id->toBe($order->id);
});

test('an unsigned request records nothing', function () {
    $order = pendingSepayOrder();

    $this->postJson('/api/payment/sepay/webhook', sepayWebhookPayload($order))->assertUnauthorized();

    expect(PaymentTransaction::count())->toBe(0);
});

test('the webhook stores the bank reference and time', function () {
    $order = pendingSepayOrder();

    postSepayWebhook(sepayWebhookPayload($order, [
        'referenceCode' => 'FT123',
        'transactionDate' => '2026-12-07 10:00:00',
    ]))->assertOk();

    expect($record = PaymentTransaction::sole())->reference_code->toBe('FT123')
        ->and($record->bank_at->equalTo('2026-12-07 10:00:00+07:00'))->toBeTrue();
});

test('an unreadable bank time or reference never rejects the webhook', function (mixed $date) {
    $order = pendingSepayOrder();

    postSepayWebhook(sepayWebhookPayload($order, ['transactionDate' => $date, 'referenceCode' => 42]))->assertOk();

    expect(PaymentTransaction::sole())->bank_at->toBeNull()->reference_code->toBeNull();
})->with(['garbage' => 'soon', 'not a string' => [[1]], 'impossible' => '2026-13-45 99:00:00']);
