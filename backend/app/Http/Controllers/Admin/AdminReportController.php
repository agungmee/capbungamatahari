<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminReportController extends Controller
{
    use RespondsJson;

    private const PAID_STATUSES = ['dibayar', 'diproses', 'dikirim', 'selesai'];

    /**
     * GET /admin/reports/sales?from=&to=&group_by=day|product|category|payment[&format=csv]
     *
     * data: { rows: [{label, orders, gross, discount, net, ...}], totals: {…} }
     */
    public function sales(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'group_by' => ['nullable', 'in:day,product,category,payment'],
            // Filter detail status bayar: paid (default) | unpaid | all
            // (all = lunas + menunggu bayar; pembatalan tidak ikut laporan).
            'payment_status' => ['nullable', 'in:paid,unpaid,all'],
            'format' => ['nullable', 'in:csv'],
        ]);

        $groupBy = $data['group_by'] ?? 'day';

        $query = match ($data['payment_status'] ?? 'paid') {
            'unpaid' => Order::query()
                ->select('orders.*')
                ->where('orders.status', 'menunggu_pembayaran'),
            'all' => Order::query()
                ->select('orders.*')
                ->whereIn('orders.status', [...self::PAID_STATUSES, 'menunggu_pembayaran']),
            default => Order::query()
                ->select('orders.*')
                ->whereIn('orders.status', self::PAID_STATUSES),
        };

        if (! empty($data['from'])) {
            $query->whereDate('orders.created_at', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('orders.created_at', '<=', $data['to']);
        }

        $orders = $query->with(['items.variant.product.category'])->get();

        $rows = match ($groupBy) {
            'product' => $this->groupBy($orders, function (Order $o) {
                $map = [];
                foreach ($o->items as $item) {
                    $key = $item->product_name_snapshot;
                    $map[$key] ??= ['label' => $key, 'orders' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0, 'shipping' => 0, 'qty' => 0];
                    $map[$key]['orders']++;
                    $map[$key]['qty'] += $item->quantity;
                    $map[$key]['gross'] += $item->subtotal;
                    $map[$key]['shipping'] += 0;
                    $map[$key]['discount'] += 0;
                }

                return $map;
            }),
            'category' => $this->groupBy($orders, function (Order $o) {
                $map = [];
                foreach ($o->items as $item) {
                    $category = $item->variant?->product?->category;
                    $key = $category?->name ?? 'Lainnya';
                    $map[$key] ??= ['label' => $key, 'orders' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0, 'shipping' => 0, 'qty' => 0];
                    $map[$key]['orders']++;
                    $map[$key]['qty'] += $item->quantity;
                    $map[$key]['gross'] += $item->subtotal;
                }

                return $map;
            }),
            'payment' => $this->groupBy($orders, fn (Order $o) => [
                $o->payment_method => [
                    'label' => $o->payment_method,
                    'orders' => 1,
                    'gross' => $o->subtotal,
                    'discount' => $o->discount,
                    'net' => $o->total,
                    'shipping' => $o->shipping_cost,
                    'qty' => $o->items->sum('quantity'),
                ],
            ]),
            default => $this->groupBy($orders, fn (Order $o) => [
                $o->created_at->format('Y-m-d') => [
                    'label' => $o->created_at->format('Y-m-d'),
                    'orders' => 1,
                    'gross' => $o->subtotal,
                    'discount' => $o->discount,
                    'net' => $o->total,
                    'shipping' => $o->shipping_cost,
                    'qty' => $o->items->sum('quantity'),
                ],
            ]),
        };

        // Hitung ulang net/discount utk group product & category (dari sisi order)
        foreach ($rows as &$row) {
            if ($row['net'] === 0) {
                $row['net'] = max(0, $row['gross'] - $row['discount']);
            }
        }
        unset($row);

        $totals = [
            'orders' => $orders->count(),
            'gross' => (int) $orders->sum('subtotal'),
            'discount' => (int) $orders->sum('discount'),
            'net' => (int) $orders->sum('total'),
            'shipping' => (int) $orders->sum('shipping_cost'),
        ];

        $rows = collect($rows)->sortByDesc('net')->values()->all();

        if (($data['format'] ?? null) === 'csv') {
            return $this->csv($groupBy, $rows, $totals);
        }

        // Ringkasan pemisah "sudah dibayar" vs "belum dibayar" utk rentang
        // yang sama — ditampilkan sebagai dua kartu terpisah di halaman
        // laporan (lunas = pendapatan, belum = nilai potensial menunggu bayar).
        $paidQuery = Order::query()->whereIn('status', self::PAID_STATUSES);
        $unpaidQuery = Order::query()->where('status', 'menunggu_pembayaran');
        foreach ([$paidQuery, $unpaidQuery] as $query) {
            if (! empty($data['from'])) {
                $query->whereDate('created_at', '>=', $data['from']);
            }
            if (! empty($data['to'])) {
                $query->whereDate('created_at', '<=', $data['to']);
            }
        }

        $summary = [
            'paid' => [
                'orders' => (clone $paidQuery)->count(),
                'total' => (int) (clone $paidQuery)->sum('total'),
            ],
            'unpaid' => [
                'orders' => (clone $unpaidQuery)->count(),
                'total' => (int) (clone $unpaidQuery)->sum('total'),
            ],
        ];

        return $this->ok(['rows' => $rows, 'totals' => $totals, 'summary' => $summary]);
    }

    /**
     * @param  callable(Order): array<string, array>  $bucket
     * @return array<string, array>
     */
    private function groupBy($orders, callable $bucket): array
    {
        $rows = [];

        foreach ($orders as $order) {
            foreach ($bucket($order) as $key => $values) {
                $rows[$key] ??= $values + ['orders' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0, 'shipping' => 0, 'qty' => 0];
                $rows[$key]['orders'] += $values['orders'] ?? 0;
                $rows[$key]['gross'] += $values['gross'] ?? 0;
                $rows[$key]['discount'] += $values['discount'] ?? 0;
                $rows[$key]['net'] += $values['net'] ?? 0;
                $rows[$key]['shipping'] += $values['shipping'] ?? 0;
                $rows[$key]['qty'] += $values['qty'] ?? 0;
            }
        }

        ksort($rows);

        return $rows;
    }

    private function csv(string $groupBy, array $rows, array $totals)
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, ['group_by', 'label', 'orders', 'qty', 'gross', 'discount', 'net', 'shipping'], ',', '"', '\\');

        foreach ($rows as $row) {
            fputcsv($handle, [
                $groupBy, $row['label'], $row['orders'], $row['qty'] ?? 0,
                $row['gross'], $row['discount'], $row['net'], $row['shipping'],
            ], ',', '"', '\\');
        }

        fputcsv($handle, ['TOTAL', '', $totals['orders'], '', $totals['gross'], $totals['discount'], $totals['net'], $totals['shipping']], ',', '"', '\\');

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="sales-'.now()->format('Ymd').'.csv"',
        ]);
    }
}
