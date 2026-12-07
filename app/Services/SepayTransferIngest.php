<?php

namespace App\Services;

use App\Jobs\SendOrderConfirmationEmail;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Support\Vnd;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** The only path from "money arrived" to "order paid", shared by the webhook and reconciliation. */
final class SepayTransferIngest
{
    public function __construct(private readonly OrderStatusService $orderStatus) {}

    /**
     * Stores the transfer and applies it to its order. `outcome` on the returned row is what is stored;
     * `attemptOutcome` is the result of this delivery (a bad replay never downgrades a matched row).
     *
     * @param  array{provider_transaction_id: ?string, sepay_uuid: ?string, account_number: string, amount: int, content: ?string, code: ?string, reference_code: ?string, bank_at: ?\Illuminate\Support\Carbon}  $transfer
     */
    public function ingest(array $transfer): PaymentTransaction
    {
        // Written before processing so a crash or rollback still leaves a trace.
        $record = Cache::lock('sepay:ingest:'.hash('sha256', implode('|', [
            $transfer['account_number'], $transfer['amount'], $transfer['reference_code'],
        ])), 15)->block(5, fn (): PaymentTransaction => $this->findOrInsert($transfer));

        $id = $record->id;
        // The webhook and the poller can hold the same row: judge and write it on a fresh, locked copy.
        [$record, $paidOrderId] = DB::transaction(
            fn (): array => $this->settle(PaymentTransaction::query()->lockForUpdate()->findOrFail($id), $transfer),
            3,
        );

        if ($paidOrderId !== null) {
            SendOrderConfirmationEmail::dispatch($paidOrderId)->onQueue('emails');
        }

        return $record;
    }

    /**
     * @param  array<string, mixed>  $transfer
     * @return array{0: PaymentTransaction, 1: ?int} the row, and the order this delivery just paid
     */
    private function settle(PaymentTransaction $record, array $transfer): array
    {
        // Two rows could be this transfer, or a person already closed it: no delivery of it may move an order.
        if ($record->resolved_at || $record->outcome === PaymentTransaction::OUTCOME_NEEDS_REVIEW) {
            $record->attemptOutcome = $record->outcome;

            return [$record, null];
        }

        $configuredAccount = trim((string) config('services.sepay.account_number'));
        if ($configuredAccount === '' || ! hash_equals($configuredAccount, $transfer['account_number'])) {
            return [$this->reject($record, 'wrong_account', null), null];
        }

        [$order, $changed, $rejection] = $this->apply($record, $transfer);
        if ($rejection !== null) {
            return [$this->reject($record, $rejection, $order?->id), null];
        }

        // A replay of a matched transfer must not close a review opened by cancelling its order.
        if ($record->outcome !== PaymentTransaction::OUTCOME_MATCHED) {
            $record->update(['order_id' => $order->id, 'outcome' => PaymentTransaction::OUTCOME_MATCHED, 'needs_review' => false]);
        }
        $record->attemptOutcome = PaymentTransaction::OUTCOME_MATCHED;

        return [$record, $changed ? $order->id : null];
    }

    /** @param array<string, mixed> $transfer */
    private function findOrInsert(array $transfer): PaymentTransaction
    {
        $ids = array_filter([
            'provider_transaction_id' => $transfer['provider_transaction_id'],
            'sepay_uuid' => $transfer['sepay_uuid'],
        ]);
        $values = [
            'account_number' => $transfer['account_number'],
            'amount' => $transfer['amount'],
            'content' => $transfer['content'],
            'reference_code' => $transfer['reference_code'],
            'bank_at' => $transfer['bank_at'],
        ];

        foreach ($ids as $column => $id) {
            if ($record = PaymentTransaction::where($column, $id)->first()) {
                return $record;
            }
        }

        $twins = $this->twins($transfer, array_keys($ids));

        if ($twins->count() === 1) {
            $twin = $twins->first();
            $twin->fill($ids);
            $twin->bank_at ??= $transfer['bank_at'];
            $twin->save();

            return $twin;
        }

        // Same memo from the other channel under another reference: possibly this money, so a person decides.
        $suspect = $twins->isNotEmpty() || ($transfer['content'] !== null && $this
            ->otherChannel($transfer, array_keys($ids))->where('content', $transfer['content'])->exists());

        return PaymentTransaction::create($ids + $values + [
            'outcome' => $suspect ? PaymentTransaction::OUTCOME_NEEDS_REVIEW : 'received',
            'needs_review' => $suspect,
        ]);
    }

    /** Whether this transfer already has a row, under either channel's id. Reads only. */
    public function knows(array $transfer): bool
    {
        return PaymentTransaction::where('sepay_uuid', $transfer['sepay_uuid'])->exists()
            || $this->twins($transfer, ['sepay_uuid'])->isNotEmpty();
    }

    /**
     * The other channel may have stored this transfer under its own kind of id.
     *
     * @param  array<string, mixed>  $transfer
     * @param  array<int, string>  $missing  id columns the candidate row must not have yet
     * @return \Illuminate\Support\Collection<int, PaymentTransaction>
     */
    private function twins(array $transfer, array $missing): Collection
    {
        if ($transfer['reference_code'] === null) {
            return collect();
        }

        return $this->otherChannel($transfer, $missing)
            ->where('reference_code', $transfer['reference_code'])
            ->get()
            ->toBase();
    }

    /** @param array<string, mixed> $transfer @param array<int, string> $missing */
    private function otherChannel(array $transfer, array $missing): Builder
    {
        $query = PaymentTransaction::query()
            ->where('account_number', $transfer['account_number'])
            ->where('amount', $transfer['amount']);
        foreach ($missing as $column) {
            $query->whereNull($column);
        }

        return $query;
    }

    /** @param array<string, mixed> $transfer @return array{0: ?Order, 1: bool, 2: ?string} */
    private function apply(PaymentTransaction $record, array $transfer): array
    {
        $references = collect([
            $transfer['code'],
            ...preg_split('/[^A-Z0-9]+/', strtoupper($transfer['content'] ?? ''), -1, PREG_SPLIT_NO_EMPTY),
        ])->filter(fn ($value) => is_string($value) && strlen($value) >= 4 && strlen($value) <= 40)
            ->map(fn ($value) => strtoupper(trim($value)))
            ->unique()
            ->values();

        $transactionIds = array_values(array_filter([$record->provider_transaction_id, $record->sepay_uuid]));

        $orders = Order::query()->whereIn('payment_reference', $references)->lockForUpdate()->get();
        $order = $orders->first();

        if ($orders->count() !== 1 || $order->payment_method !== Order::PAYMENT_METHOD_SEPAY) {
            return [null, false, 'order_not_found'];
        }

        if ($order->payment_status === Order::PAYMENT_STATUS_PAID
            && in_array($order->payment_transaction_id, $transactionIds, true)) {
            return [$order, false, null];
        }

        if (Order::query()->whereIn('payment_transaction_id', $transactionIds)->where('id', '!=', $order->id)->exists()) {
            return [$order, false, 'transaction_reused'];
        }

        // Expiry is judged by when the bank saw the money, not by when we heard about it.
        if ($order->payment_status !== Order::PAYMENT_STATUS_PENDING
            || $order->status !== Order::STATUS_PENDING
            || optional($order->payment_expires_at)->lessThan($transfer['bank_at'] ?? now())) {
            return [$order, false, 'order_not_payable'];
        }

        if ($transfer['amount'] !== Vnd::fromDecimal($order->grand_total)) {
            return [$order, false, 'amount_mismatch'];
        }

        $order->forceFill([
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_transaction_id' => $transactionIds[0],
        ])->save();
        $this->orderStatus->transition($order, Order::STATUS_CONFIRMED, 'SePay payment confirmed.');

        return [$order->refresh(), true, null];
    }

    private function reject(PaymentTransaction $record, string $outcome, ?int $orderId): PaymentTransaction
    {
        // A bad replay must not hide that this money was already applied to an order.
        if ($record->outcome !== PaymentTransaction::OUTCOME_MATCHED) {
            $record->update(['order_id' => $orderId, 'outcome' => $outcome, 'needs_review' => true]);
        }

        Log::warning('SePay transfer rejected.', [
            'provider_transaction_id' => $record->provider_transaction_id,
            'sepay_uuid' => $record->sepay_uuid,
            'outcome' => $outcome,
            'order_id' => $orderId,
            'amount' => $record->amount,
        ]);
        $record->attemptOutcome = $outcome;

        return $record;
    }
}
