<?php

namespace App\Services;

use App\Models\Order;
use InvalidArgumentException;

class OrderStatusService
{
    public function transition(Order $order, string $nextStatus, ?string $note = null): Order
    {
        if (! in_array($nextStatus, Order::STATUSES, true)) {
            throw new InvalidArgumentException('Trạng thái đơn hàng không hợp lệ.');
        }

        if ($order->status === $nextStatus) {
            return $order;
        }

        $allowed = [
            Order::STATUS_PENDING => [Order::STATUS_CONFIRMED, Order::STATUS_CANCELLED],
            Order::STATUS_CONFIRMED => [Order::STATUS_PROCESSING, Order::STATUS_CANCELLED],
            Order::STATUS_PROCESSING => [Order::STATUS_SHIPPED, Order::STATUS_CANCELLED],
            Order::STATUS_SHIPPED => [Order::STATUS_DELIVERED],
            Order::STATUS_DELIVERED => [],
            Order::STATUS_CANCELLED => [],
        ];

        if (! in_array($nextStatus, $allowed[$order->status] ?? [], true)) {
            throw new InvalidArgumentException('Không thể chuyển trạng thái đơn hàng hiện tại.');
        }

        $fromStatus = $order->status;
        $order->update(['status' => $nextStatus]);

        if (method_exists($order, 'statusHistory') && class_exists(\App\Models\OrderStatusHistory::class)) {
            $order->statusHistory()->create([
                'from_status' => $fromStatus,
                'to_status' => $nextStatus,
                'note' => $note,
            ]);
        }

        return $order->refresh();
    }
}
