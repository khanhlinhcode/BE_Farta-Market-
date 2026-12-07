<?php

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

// pendingSepayOrder() and postSepayWebhook() come from PaymentTransactionLogTest.php.
function underpaidTransfer(): PaymentTransaction
{
    postSepayWebhook(sepayWebhookPayload(pendingSepayOrder(), ['transferAmount' => 100000]))->assertOk();

    return PaymentTransaction::sole();
}

function actingAsReviewer(): User
{
    Sanctum::actingAs($admin = User::factory()->admin()->create());

    return $admin;
}

function resolveTransfer(PaymentTransaction $record, array $body)
{
    return test()->postJson("/api/admin/payment-transactions/{$record->id}/resolve", $body);
}

test('every rejected transfer opens a review and the webhook answers success', function (array $overrides, string $outcome) {
    postSepayWebhook(sepayWebhookPayload(pendingSepayOrder(), $overrides))->assertOk()->assertJson(['success' => true]);

    expect(PaymentTransaction::sole())->outcome->toBe($outcome)->needs_review->toBeTrue();
})->with([
    'wrong amount' => [['transferAmount' => 5], 'amount_mismatch'],
    'wrong memo' => [['code' => null, 'content' => 'x'], 'order_not_found'],
]);

test('a transfer to another account stays 422 and still opens a review', function () {
    postSepayWebhook(sepayWebhookPayload(pendingSepayOrder(), ['accountNumber' => '999']))->assertStatus(422);

    expect(PaymentTransaction::sole())->needs_review->toBeTrue();
});

test('cancelling a paid order reopens its transfer, and a replay does not close it', function () {
    $order = pendingSepayOrder();
    postSepayWebhook(sepayWebhookPayload($order))->assertOk();
    expect(PaymentTransaction::sole())->needs_review->toBeFalse();

    app(OrderStatusService::class)->transition($order->fresh(), Order::STATUS_CANCELLED);
    postSepayWebhook(sepayWebhookPayload($order))->assertOk();

    expect(PaymentTransaction::sole())->needs_review->toBeTrue()->outcome->toBe('matched');
});

test('an admin lists open reviews and records a manual refund once', function () {
    $record = underpaidTransfer();
    $admin = actingAsReviewer();

    $this->getJson('/api/admin/payment-transactions?open=1')->assertOk()->assertJsonPath('data.0.id', $record->id);
    resolveTransfer($record, ['resolution' => 'refunded', 'note' => 'hoàn tay', 'refund_amount' => 100000, 'refund_reference' => 'FT9'])->assertOk();
    resolveTransfer($record, ['resolution' => 'dismissed', 'note' => 'again'])->assertStatus(409);

    expect($record->fresh())->needs_review->toBeFalse()->resolution->toBe('refunded')
        ->refund_amount->toBe(100000)->resolved_by->toBe($admin->id);
    $this->getJson('/api/admin/payment-transactions?open=1')->assertJsonCount(0, 'data');
});

test('a refund above the received amount or without a note is rejected', function () {
    $record = underpaidTransfer();
    actingAsReviewer();

    resolveTransfer($record, ['resolution' => 'refunded', 'note' => 'x', 'refund_amount' => 100001, 'refund_reference' => 'FT9'])
        ->assertJsonValidationErrors('refund_amount');
    resolveTransfer($record, ['resolution' => 'handled'])->assertJsonValidationErrors('note');
    expect($record->fresh())->needs_review->toBeTrue();
});

test('staff cannot list or resolve', function () {
    $record = underpaidTransfer();
    Sanctum::actingAs(User::factory()->staff()->create());

    $this->getJson('/api/admin/payment-transactions')->assertForbidden();
    resolveTransfer($record, ['resolution' => 'handled', 'note' => 'x'])->assertForbidden();
});

test('the migration queues transfers left unfinished before the queue existed', function () {
    $migration = require database_path('migrations/2026_12_08_000002_add_review_columns_to_payment_transactions.php');
    $migration->down();
    foreach (['matched', 'received', 'amount_mismatch'] as $outcome) {
        DB::table('payment_transactions')->insert([
            'provider_transaction_id' => $outcome, 'account_number' => '1', 'amount' => 1, 'outcome' => $outcome,
        ]);
    }

    $migration->up();

    expect(PaymentTransaction::where('needs_review', true)->orderBy('outcome')->pluck('outcome')->all())
        ->toBe(['amount_mismatch', 'received']);
});
