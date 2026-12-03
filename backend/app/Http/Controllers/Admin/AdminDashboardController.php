<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminDashboardController extends Controller
{
    use RespondsJson;

    public function summary(Request $request)
    {
        $today = now()->startOfDay();

        $todaySales = Order::whereIn('status', ['dibayar', 'diproses', 'dikirim', 'selesai'])
            ->where('created_at', '>=', $today)
            ->sum('total');

        $newOrders = Order::where('created_at', '>=', $today)->count();

        $pendingShipment = Order::whereIn('status', ['dibayar', 'diproses'])->count();

        $lowStock = ProductVariant::whereRaw('stock - reserved_stock <= 5')->count();

        // 7 hari terakhir (termasuk hari ini)
        $sales7d = collect(range(6, 0))->map(function (int $offset) {
            $day = now()->subDays($offset)->startOfDay();

            return [
                'date' => $day->format('Y-m-d'),
                'total' => (int) Order::whereIn('status', ['dibayar', 'diproses', 'dikirim', 'selesai'])
                    ->whereBetween('created_at', [$day, $day->copy()->endOfDay()])
                    ->sum('total'),
            ];
        })->values();

        $topProducts = Order::query()
            ->selectRaw("order_items.product_name_snapshot as name,
                SUM(order_items.quantity)::int as qty,
                SUM(order_items.subtotal)::int as revenue")
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->whereIn('orders.status', ['dibayar', 'diproses', 'dikirim', 'selesai'])
            ->groupBy('order_items.product_name_snapshot')
            ->orderByDesc('qty')
            ->limit(5)
            ->get()
            ->all();

        $recent = Order::with(['items', 'shipment', 'payment', 'statusLogs'])
            ->latest('created_at')
            ->limit(5)
            ->get();

        return $this->ok([
            'today_sales' => (int) $todaySales,
            'new_orders' => $newOrders,
            'pending_shipment' => $pendingShipment,
            'low_stock' => $lowStock,
            'sales_7d' => $sales7d,
            'top_products' => $topProducts,
            'recent_orders' => OrderResource::collection($recent, false),
        ]);
    }
}
