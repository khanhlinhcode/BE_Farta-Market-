<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'total_users'    => User::count(),
            'total_products' => Product::count(),
            'total_orders'   => Order::count(),
            'total_revenue'  => Order::where('status', 'completed')->sum('total_amount'),
        ]);
    }

    public function summary(): JsonResponse
    {
        $today = now()->startOfDay();

        return response()->json([
            'orders_today'   => Order::where('created_at', '>=', $today)->count(),
            'revenue_today'  => Order::where('status', 'completed')->where('created_at', '>=', $today)->sum('total_amount'),
            'new_users_today' => User::where('created_at', '>=', $today)->count(),
            'pending_orders' => Order::where('status', 'pending')->count(),
        ]);
    }

    public function revenueChart(Request $request): JsonResponse
    {
        $days = (int) $request->get('days', 30);

        $data = Order::where('status', 'completed')
            ->where('created_at', '>=', now()->subDays($days))
            ->select(DB::raw('DATE(created_at) as date'), DB::raw('SUM(total_amount) as revenue'))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return response()->json($data);
    }

    public function topProducts(Request $request): JsonResponse
    {
        $limit = (int) $request->get('limit', 10);

        $data = DB::table('order_items')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.status', 'completed')
            ->select(
                'products.id',
                'products.name',
                DB::raw('SUM(order_items.quantity) as total_sold'),
                DB::raw('SUM(order_items.quantity * order_items.price) as total_revenue')
            )
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('total_sold')
            ->limit($limit)
            ->get();

        return response()->json($data);
    }
}
