<?php

use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

// pendingSepayOrder() comes from PaymentTransactionLogTest.php.
function reconcileOrder(): Order
{
    $order = pendingSepayOrder();
    config()->set('services.sepay.api_token', 'test-token');
    Sleep::fake();

    return $order;
}

function apiRow(Order $order, array $overrides = []): array
{
    return array_merge([
        'id' => 'a1b2c3d4-0000-4000-8000-000000000001',
        'transaction_date' => now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),
        'account_number' => (string) config('services.sepay.account_number'),
        'transfer_type' => 'in',
        'amount_in' => 110000,
        'transaction_content' => $order->payment_reference,
        'reference_number' => 'FT123',
        'code' => $order->payment_reference,
    ], $overrides);
}

function apiPage(array $rows, bool $more = false): array
{
    return ['status' => 'success', 'data' => $rows, 'meta' => ['pagination' => ['has_more' => $more]]];
}

test('report mode lists a missing transfer and writes nothing', function () {
    $order = reconcileOrder();
    Http::fake(['*' => Http::response(apiPage([apiRow($order)]))]);

    $this->artisan('payments:reconcile')->expectsOutputToContain('a1b2c3d4-0000-4000-8000-000000000001')->assertSuccessful();

    expect(PaymentTransaction::count())->toBe(0)
        ->and(Cache::get('sepay:reconcile:last_success'))->toBeNull()
        ->and($order->fresh()->payment_status)->toBe(Order::PAYMENT_STATUS_PENDING);
});

test('apply confirms the order for a transfer the webhook never sent, once', function () {
    $order = reconcileOrder();
    Http::fake(['*' => Http::response(apiPage([apiRow($order)]))]);

    $this->artisan('payments:reconcile --apply')->assertSuccessful();
    $this->artisan('payments:reconcile --apply')->assertSuccessful();

    expect($order->fresh()->payment_status)->toBe(Order::PAYMENT_STATUS_PAID)
        ->and(PaymentTransaction::sole())->outcome->toBe('matched')
        ->and(Cache::get('sepay:reconcile:last_success'))->not->toBeNull();
});

test('it reads every page and ignores other accounts and outgoing money', function () {
    $order = reconcileOrder();
    Http::fake(['*' => Http::sequence()
        ->push(apiPage([apiRow($order, ['account_number' => '999']), apiRow($order, ['transfer_type' => 'out'])], true))
        ->push(apiPage([apiRow($order)]))]);

    $this->artisan('payments:reconcile --apply')->assertSuccessful();

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token')
        && str_contains($request->url(), 'transaction_date_from=')
        && str_contains($request->url(), 'page=2'));
    expect(PaymentTransaction::count())->toBe(1);
});

test('a 401 or 500 exits non-zero and keeps the cursor', function (int $status) {
    reconcileOrder();
    Cache::forever('sepay:reconcile:last_success', $before = now()->subDay()->toIso8601String());
    Http::fake(['*' => Http::response([], $status)]);

    $this->artisan('payments:reconcile --apply')->assertFailed();

    expect(Cache::get('sepay:reconcile:last_success'))->toBe($before);
})->with([401, 500]);

test('without a token it does nothing and exits zero', function () {
    reconcileOrder();
    config()->set('services.sepay.api_token', null);
    Http::fake();

    $this->artisan('payments:reconcile --apply')->assertSuccessful();

    Http::assertNothingSent();
});
