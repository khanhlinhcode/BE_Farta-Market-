<?php

namespace App\Services;

use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Support\IdempotencyHasher;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PaymentAttemptService
{
    public function __construct(
        private readonly SePayService $sePay,
        private readonly CouponService $coupons,
        private readonly OrderStatusService $statuses,
    ) {}

    public function createPendingPayment($user, array $data, string $idempotencyKey): array
    {
        $data['payment_method'] = Order::PAYMENT_METHOD_SEPAY;
        $payloadHash = IdempotencyHasher::hash($data);
        $userId = (int) $user->id;

        try {
            return Cache::lock('payment:create:'.hash('sha256', "user:{$userId}|{$idempotencyKey}"), 15)
                ->block(5, fn () => DB::transaction(function () use ($data, $payloadHash, $idempotencyKey, $userId) {
                    $existing = IdempotencyKey::query()
                        ->where('idempotency_key', $idempotencyKey)
                        ->where('user_id', $userId)
                        ->where('expires_at', '>', now())
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                            throw new HttpResponseException(response()->json([
                                'message' => 'Idempotency key đã được dùng với request khác.',
                            ], 409));
                        }

                        $order = Order::query()->lockForUpdate()->findOrFail($existing->order_id);
                        $attempt = $order->paymentAttempts()->latest('id')->firstOrFail();
                        return [$order, $attempt, true];
                    }

                    $order = Order::create([
                        'user_id' => $userId,
                        'fullname' => $data['customer_name'],
                        'address' => $data['address'],
                        'phone' => $data['customer_phone'],
                        'email' => $data['email'],
                        'note' => $data['note'] ?? null,
                        'status' => Order::STATUS_PENDING,
                        'payment_method' => Order::PAYMENT_METHOD_SEPAY,
                        'payment_status' => Order::PAYMENT_STATUS_PENDING,
                        'idempotency_key' => $idempotencyKey,
                    ]);

                    $products = Product::query()
                        ->whereIn('id', collect($data['products'])->pluck('product_id')->sort()->values())
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');
                    $subtotal = 0;

                    foreach ($data['products'] as $line) {
                        $product = $products->get((int) $line['product_id']);
                        $quantity = (int) $line['quantity'];
                        if (! $product || ! $product->is_active) {
                            abort(422, 'Sản phẩm không khả dụng hoặc đã ngưng kinh doanh.');
                        }
                        if ((int) $product->inventory < $quantity) {
                            abort(422, "Sản phẩm {$product->name} không đủ tồn kho.");
                        }

                        $product->decrement('inventory', $quantity);
                        $unitPrice = (int) $product->price;
                        $lineTotal = $unitPrice * $quantity;
                        $subtotal += $lineTotal;
                        $order->details()->create([
                            'product_id' => $product->id,
                            'quantity' => $quantity,
                            'unit_price' => $unitPrice,
                            'product_name' => $product->name,
                            'line_total' => $lineTotal,
                        ]);
                    }

                    $discount = 0;
                    if (! empty($data['coupon_code'])) {
                        $result = $this->coupons->validate($data['coupon_code'], $subtotal, $userId, true);
                        $discount = (float) $result['discount_amount'];
                        $order->forceFill([
                            'coupon_id' => $result['coupon']->id,
                            'discount_amount' => $discount,
                        ])->save();
                    }

                    $shipping = $subtotal > 0 && $subtotal < 200000 ? 20000 : 0;
                    $order->forceFill([
                        'subtotal' => $subtotal,
                        'shipping_fee' => $shipping,
                        'discount_amount' => min(max($discount, 0), $subtotal),
                        'grand_total' => $subtotal + $shipping - min(max($discount, 0), $subtotal),
                    ])->save();

                    $reference = $this->sePay->merchantReference($order->id, $idempotencyKey);
                    $attempt = $order->paymentAttempts()->create([
                        'provider' => PaymentAttempt::PROVIDER_SEPAY,
                        'merchant_reference' => $reference,
                        'expected_amount' => (int) round($order->grand_total),
                        'status' => PaymentAttempt::STATUS_PENDING,
                        'expires_at' => now()->addMinutes(15),
                    ]);

                    IdempotencyKey::create([
                        'idempotency_key' => $idempotencyKey,
                        'payload_hash' => $payloadHash,
                        'user_id' => $userId,
                        'order_id' => $order->id,
                        'expires_at' => now()->addHours(24),
                    ]);

                    return [$order, $attempt, false];
                }));
        } catch (LockTimeoutException $exception) {
            throw new RuntimeException('PAYMENT_LOCK_TIMEOUT', 0, $exception);
        }
    }

    public function handleWebhook(array $event): array
    {
        return DB::transaction(function () use ($event): array {
            $attempt = PaymentAttempt::query()
                ->where('merchant_reference', $event['merchant_reference'] ?? '')
                ->lockForUpdate()
                ->first();

            if (! $attempt) {
                return ['status' => 'ignored', 'duplicate' => false, 'conflict' => false, 'order_id' => null];
            }

            $known = PaymentAttempt::query()
                ->where('provider_transaction_id', $event['id'])
                ->lockForUpdate()
                ->first();
            if ($known) {
                return [
                    'status' => $known->id === $attempt->id ? 'duplicate' : 'conflict',
                    'duplicate' => $known->id === $attempt->id,
                    'conflict' => $known->id !== $attempt->id,
                    'order_id' => $known->order_id,
                ];
            }

            if ($attempt->status !== PaymentAttempt::STATUS_PENDING || $attempt->expires_at->isPast()) {
                return ['status' => 'expired', 'duplicate' => false, 'conflict' => false, 'order_id' => $attempt->order_id];
            }
            if ((int) $event['amount'] !== (int) $attempt->expected_amount) {
                return ['status' => 'amount_mismatch', 'duplicate' => false, 'conflict' => true, 'order_id' => $attempt->order_id];
            }

            $order = Order::query()->lockForUpdate()->findOrFail($attempt->order_id);
            $attempt->forceFill([
                'provider_transaction_id' => $event['id'],
                'received_amount' => $event['amount'],
                'provider_reference' => $event['reference_code'],
                'transfer_content' => $event['content'],
                'payload_hash' => $event['payload_hash'],
                'status' => PaymentAttempt::STATUS_PAID,
                'paid_at' => now(),
            ])->save();
            $order->update(['payment_status' => Order::PAYMENT_STATUS_PAID]);
            $this->statuses->transition($order, Order::STATUS_CONFIRMED, 'SePay payment confirmed.');

            return ['status' => 'paid', 'duplicate' => false, 'conflict' => false, 'order_id' => $order->id];
        }, 3);
    }

    public function expirePending(int $limit = 100): int
    {
        $count = 0;
        PaymentAttempt::query()
            ->where('provider', PaymentAttempt::PROVIDER_SEPAY)
            ->where('status', PaymentAttempt::STATUS_PENDING)
            ->where('expires_at', '<=', now())
            ->limit($limit)
            ->pluck('id')
            ->each(function (int $id) use (&$count): void {
                DB::transaction(function () use ($id, &$count): void {
                    $attempt = PaymentAttempt::query()->lockForUpdate()->find($id);
                    if (! $attempt || $attempt->status !== PaymentAttempt::STATUS_PENDING || $attempt->expires_at->isFuture()) {
                        return;
                    }
                    $order = Order::query()->lockForUpdate()->findOrFail($attempt->order_id);
                    $products = Product::query()
                        ->whereIn('id', $order->details()->pluck('product_id'))
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');
                    foreach ($order->details as $detail) {
                        if ($product = $products->get($detail->product_id)) {
                            $product->increment('inventory', (int) $detail->quantity);
                        }
                    }
                    $attempt->update(['status' => PaymentAttempt::STATUS_EXPIRED]);
                    $order->update(['payment_status' => Order::PAYMENT_STATUS_FAILED]);
                    if ($order->status === Order::STATUS_PENDING) {
                        $this->statuses->transition($order, Order::STATUS_CANCELLED, 'SePay payment expired.');
                    }
                    $count++;
                }, 3);
            });
        return $count;
    }
}
