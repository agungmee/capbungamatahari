<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Pesanan menunggu_pembayaran yang lewat expires_at → kedaluwarsa + stok dilepas.
 * Dijadwalkan tiap menit (routes/console.php).
 */
class ReleaseExpiredOrders extends Command
{
    protected $signature = 'orders:release-expired';

    protected $description = 'Tandai pesanan kedaluwarsa dan lepas reserve stok';

    public function handle(OrderService $orders): int
    {
        $expired = Order::where('status', Order::STATUS_AWAITING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            // Bukti sudah diunggah → tunggu keputusan admin, jangan dilepas.
            ->whereDoesntHave('payment', fn ($q) => $q->where('status', \App\Models\Payment::STATUS_AWAITING_VERIFICATION))
            ->get();

        foreach ($expired as $order) {
            try {
                $orders->transition($order, 'kedaluwarsa', null, 'Pembayaran tidak diterima dalam batas waktu.');
                $this->line('Kedaluwarsa: '.$order->order_number);
            } catch (\Throwable $e) {
                Log::warning('orders.release_failed', [
                    'order_number' => $order->order_number,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info(count($expired).' pesanan dilepas.');

        return self::SUCCESS;
    }
}
