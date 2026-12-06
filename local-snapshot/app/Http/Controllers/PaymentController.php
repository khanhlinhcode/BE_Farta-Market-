<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\PaymentAttemptService;
use App\Services\SePayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use RuntimeException;

class PaymentController extends Controller
{
    public function create(Request $request, PaymentAttemptService $payments)
    {
        if ($request->user()->role !== 'customer') {
            return response()->json([
                'message' => 'Vui lòng đăng nhập bằng tài khoản khách hàng để thanh toán SePay.',
            ], 403);
        }

        $idempotencyKey = $request->header('X-Idempotency-Key');
        if (! is_string($idempotencyKey) || trim($idempotencyKey) === '') {
            return response()->json(['message' => 'Header X-Idempotency-Key là bắt buộc.'], 422);
        }

        $data = $this->validatedCheckoutData($request, $idempotencyKey);
        try {
            [$order, $attempt, $isReplay] = $payments->createPendingPayment(
                $request->user(),
                $data,
                $idempotencyKey,
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'PAYMENT_LOCK_TIMEOUT') {
                return response()->json(['message' => 'Thanh toán đang được xử lý. Vui lòng thử lại sau.'], 409);
            }
            throw $exception;
        }

        $order->load(['details.product.category', 'coupon']);
        return response()->json([
            'data' => $order,
            'payment' => $this->serializeAttempt($attempt),
            'idempotent_replay' => $isReplay,
        ], $isReplay ? 200 : 201);
    }

    public function status(Request $request, PaymentAttempt $attempt)
    {
        if ((int) $attempt->order()->value('user_id') !== (int) $request->user()->id) {
            abort(404);
        }

        return response()->json([
            'data' => $attempt->order()->with(['details.product.category', 'coupon'])->first(),
            'payment' => $this->serializeAttempt($attempt->fresh()),
        ]);
    }

    public function webhook(Request $request, SePayService $sePay, PaymentAttemptService $payments)
    {
        $event = $sePay->parseWebhook($request);
        if ($event === null) {
            Log::warning('Rejected SePay webhook.', [
                'ip' => $request->ip(),
            ]);
            return response()->json(['success' => false], 401);
        }

        $result = $payments->handleWebhook($event);
        if ($result['conflict'] || in_array($result['status'], ['amount_mismatch', 'ignored', 'expired'], true)) {
            Log::warning('SePay webhook was not applied.', [
                'transaction_hash' => hash('sha256', $event['id']),
                'status' => $result['status'],
                'order_id' => $result['order_id'],
            ]);
        }

        return response()->json([
            'success' => $result['status'] !== 'conflict',
            'status' => $result['status'],
        ]);
    }

    private function serializeAttempt(PaymentAttempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'provider' => $attempt->provider,
            'status' => $attempt->status,
            'amount' => (int) $attempt->expected_amount,
            'merchant_reference' => $attempt->merchant_reference,
            'qr_url' => app(SePayService::class)->qrUrl(
                $attempt->merchant_reference,
                (int) $attempt->expected_amount,
            ),
            'expires_at' => optional($attempt->expires_at)->toISOString(),
        ];
    }

    private function validatedCheckoutData(Request $request, string $idempotencyKey): array
    {
        $request->merge([
            'customer_name' => $request->input('customer_name', $request->input('fullname')),
            'customer_phone' => $request->input('customer_phone', $request->input('phone')),
            'idempotency_key' => $idempotencyKey,
        ]);

        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'customer_name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'min:10', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:/^[0-9]{10,11}$/'],
            'email' => ['required', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
            'coupon_code' => ['nullable', 'string', 'max:80'],
            'products' => ['required', 'array', 'min:1', 'max:50'],
            'products.*.product_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('products', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'products.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $data['coupon_code'] = isset($data['coupon_code']) && trim((string) $data['coupon_code']) !== ''
            ? strtoupper(trim((string) $data['coupon_code']))
            : null;

        return $data;
    }
}
