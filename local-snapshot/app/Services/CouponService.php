<?php

namespace App\Services;

use App\Models\Coupon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CouponService
{
    public function validate(string $code, float $subtotal, int $userId, bool $reserve = false): array
    {
        $coupon = Coupon::query()
            ->where('code', strtoupper(trim($code)))
            ->valid()
            ->lockForUpdate()
            ->first();

        if (! $coupon) {
            throw new ModelNotFoundException('Mã giảm giá không hợp lệ hoặc đã hết hạn.');
        }

        if ($coupon->min_order_value !== null && $subtotal < (float) $coupon->min_order_value) {
            throw new RuntimeException('Đơn hàng chưa đạt giá trị tối thiểu của mã giảm giá.');
        }

        $discount = $coupon->type === 'percent'
            ? $subtotal * ((float) $coupon->value / 100)
            : (float) $coupon->value;

        if ($coupon->max_discount !== null) {
            $discount = min($discount, (float) $coupon->max_discount);
        }

        return [
            'coupon' => $coupon,
            'discount_amount' => round(min(max($discount, 0), $subtotal), 2),
        ];
    }
}
