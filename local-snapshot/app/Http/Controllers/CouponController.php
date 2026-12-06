<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function validateCoupon(Request $request): JsonResponse
    {
        $request->validate([
            'code'        => 'required|string',
            'order_total' => 'required|numeric|min:0',
        ]);

        $coupon = Coupon::valid()->where('code', $request->code)->first();

        if (! $coupon) {
            return response()->json(['message' => 'Invalid or expired coupon'], 422);
        }

        if ($coupon->min_order_value && $request->order_total < $coupon->min_order_value) {
            return response()->json([
                'message' => 'Order total does not meet minimum requirement',
                'min_order_value' => $coupon->min_order_value,
            ], 422);
        }

        $discount = $coupon->type === 'percent'
            ? $request->order_total * ($coupon->value / 100)
            : $coupon->value;

        if ($coupon->max_discount) {
            $discount = min($discount, $coupon->max_discount);
        }

        return response()->json([
            'code'     => $coupon->code,
            'type'     => $coupon->type,
            'value'    => $coupon->value,
            'discount' => round($discount, 2),
        ]);
    }

    // Admin CRUD

    public function index(): JsonResponse
    {
        return response()->json(Coupon::latest()->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code'            => 'required|string|max:50|unique:coupons,code',
            'type'            => 'required|in:percent,fixed',
            'value'           => 'required|numeric|min:0',
            'min_order_value' => 'nullable|numeric|min:0',
            'max_discount'    => 'nullable|numeric|min:0',
            'usage_limit'     => 'nullable|integer|min:1',
            'starts_at'       => 'nullable|date',
            'expires_at'      => 'nullable|date|after_or_equal:starts_at',
            'is_active'       => 'boolean',
        ]);

        return response()->json(Coupon::create($data), 201);
    }

    public function show(Coupon $coupon): JsonResponse
    {
        return response()->json($coupon);
    }

    public function update(Request $request, Coupon $coupon): JsonResponse
    {
        $data = $request->validate([
            'code'            => 'sometimes|string|max:50|unique:coupons,code,' . $coupon->id,
            'type'            => 'sometimes|in:percent,fixed',
            'value'           => 'sometimes|numeric|min:0',
            'min_order_value' => 'nullable|numeric|min:0',
            'max_discount'    => 'nullable|numeric|min:0',
            'usage_limit'     => 'nullable|integer|min:1',
            'starts_at'       => 'nullable|date',
            'expires_at'      => 'nullable|date',
            'is_active'       => 'boolean',
        ]);

        $coupon->update($data);

        return response()->json($coupon);
    }

    public function destroy(Coupon $coupon): JsonResponse
    {
        $coupon->delete();

        return response()->json(['message' => 'Deleted']);
    }

    public function usageStats(Coupon $coupon): JsonResponse
    {
        return response()->json([
            'code'        => $coupon->code,
            'used_count'  => $coupon->used_count,
            'usage_limit' => $coupon->usage_limit,
            'remaining'   => $coupon->usage_limit ? $coupon->usage_limit - $coupon->used_count : null,
        ]);
    }
}
