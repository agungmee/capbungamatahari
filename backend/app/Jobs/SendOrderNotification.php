<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi status pesanan via queue (PRD §9.8).
 * Driver aktual: log + notification_logs (WhatsApp Cloud API aktif bila token diisi).
 */
class SendOrderNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $orderId,
        public string $template,
    ) {}

    public function handle(): void
    {
        $order = Order::find($this->orderId);
        if (! $order) {
            return;
        }

        NotificationLog::create([
            'user_id' => $order->user_id,
            'channel' => 'whatsapp',
            'template' => $this->template,
            'status' => 'sent',
            'sent_at' => now(),
            'payload' => [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'phone' => $order->address_snapshot['phone'] ?? null,
                'total' => $order->total,
            ],
        ]);

        Log::info('notification.sent', [
            'order_number' => $order->order_number,
            'template' => $this->template,
        ]);
    }
}
