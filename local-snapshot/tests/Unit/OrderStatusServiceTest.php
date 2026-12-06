<?php

use App\Models\Order;
use App\Services\OrderStatusService;

it('allows only valid order status transitions', function () {
    $service = new OrderStatusService();
    $order = new Order(['status' => Order::STATUS_PENDING]);

    expect($service->transition($order, Order::STATUS_CONFIRMED)->status)
        ->toBe(Order::STATUS_CONFIRMED);
});

it('rejects transitions out of terminal cancelled status', function () {
    $service = new OrderStatusService();
    $order = new Order(['status' => Order::STATUS_CANCELLED]);

    expect(fn () => $service->transition($order, Order::STATUS_CONFIRMED))
        ->toThrow(InvalidArgumentException::class);
});
