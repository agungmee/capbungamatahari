<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Services\PaymentInstructions;

/**
 * Bentuk persis Order di docs/api/contract.md.
 * $withTimeline = false untuk daftar (ringkas), true untuk detail.
 */
class OrderResource
{
    public static function make(Order $order, bool $withTimeline = true, bool $withAdminLogs = false): array
    {
        $order->loadMissing(['items', 'shipment', 'payment']);
        $payment = $order->payment;

        $data = [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'created_at' => $order->created_at->toIso8601String(),
            'expires_at' => $order->expires_at?->toIso8601String(),
            'items' => $order->items->map(fn ($i) => [
                'product_name' => $i->product_name_snapshot,
                'image' => $i->image,
                'sku' => $i->sku,
                'color' => $i->color,
                'size' => $i->size,
                'unit_price' => (int) $i->unit_price,
                'quantity' => (int) $i->quantity,
                'subtotal' => (int) $i->subtotal,
            ])->values()->all(),
            'subtotal' => (int) $order->subtotal,
            'shipping_cost' => (int) $order->shipping_cost,
            'discount' => (int) $order->discount,
            'total' => (int) $order->total,
            'payment' => [
                'method' => $order->payment_method,
                'status' => $payment?->status,
                'payment_code' => $payment?->payment_code,
                'amount' => $payment ? (int) $payment->amount : (int) $order->total,
                'unique_code' => (int) ($payment?->unique_code ?? 0),
                'instructions' => PaymentInstructions::forOrder($order),
                'paid_at' => $payment?->paid_at?->toIso8601String(),
            ],
            'address' => $order->address_snapshot,
            'shipping' => $order->shipping_snapshot ? [
                'courier' => $order->shipping_snapshot['courier'] ?? null,
                'service' => $order->shipping_snapshot['service'] ?? null,
                'cost' => (int) ($order->shipping_snapshot['cost'] ?? 0),
                'etd_days' => (int) ($order->shipping_snapshot['etd_days'] ?? 0),
            ] : null,
            'shipment' => $order->shipment ? [
                'courier' => $order->shipment->courier,
                'service' => $order->shipment->service,
                'tracking_number' => $order->shipment->tracking_number,
                'status' => $order->shipment->status,
                'shipped_at' => $order->shipment->shipped_at?->toIso8601String(),
                'delivered_at' => $order->shipment->delivered_at?->toIso8601String(),
                // Riwayat tracking dari webhook Biteship (lama → baru).
                'events' => ! $withTimeline ? [] : $order->shipment->events->map(fn (\App\Models\ShipmentEvent $e) => [
                    'status' => $e->biteship_status,
                    'label' => \App\Models\ShipmentEvent::label($e->biteship_status),
                    'note' => $e->note,
                    'occurred_at' => $e->occurred_at->toIso8601String(),
                ])->values()->all(),
                'tracking_url' => $order->shipment->biteship_tracking_id
                    ? \App\Services\BiteshipWebhook::biteshipTrackingUrl($order->shipment->biteship_tracking_id)
                    : \App\Services\BiteshipWebhook::trackingUrl(
                        $order->shipment->courier,
                        $order->shipment->tracking_number
                    ),
            ] : null,
            'timeline' => $withTimeline ? $order->statusLogs->map(fn ($l) => [
                'from_status' => $l->from_status,
                'to_status' => $l->to_status,
                'note' => $l->note,
                'created_at' => $l->created_at->toIso8601String(),
            ])->values()->all() : [],
            'voucher_code' => $order->voucher_code,
            'notes' => $order->notes,
        ];

        if ($withAdminLogs) {
            // Detail verifikasi pembayaran manual (hanya admin).
            $payment?->loadMissing('verifier');
            $data['payment']['proof'] = $payment?->proof_path ? [
                'url' => '/admin/orders/'.$order->id.'/payment-proof',
                'uploaded_at' => $payment->proof_uploaded_at?->toIso8601String(),
                'sender_name' => $payment->sender_name,
                'is_pdf' => str_ends_with(strtolower($payment->proof_path), '.pdf'),
            ] : null;
            $data['payment']['verified_at'] = $payment?->verified_at?->toIso8601String();
            $data['payment']['verified_by'] = $payment?->verifier?->name;
            $data['payment']['verification_note'] = $payment?->verification_note;

            // Berat total untuk label pengiriman.
            $order->loadMissing('items.variant');
            $data['total_weight_gram'] = (int) $order->items->sum(
                fn ($i) => (int) ($i->variant?->weight_gram ?? 0) * (int) $i->quantity
            );

            // Info pengiriman internal: ongkos aktual Biteship vs ongkir dibayar.
            if ($order->shipment && is_array($data['shipment'])) {
                $data['shipment']['biteship_order_id'] = $order->shipment->biteship_order_id;
                $data['shipment']['biteship_price'] = $order->shipment->biteship_price;
                $data['shipment']['courier_code'] = $order->shipment->courier_code;
                $data['shipment']['service_code'] = $order->shipment->service_code;
            }

            $order->loadMissing('statusLogs.actor');
            $data['logs'] = $order->statusLogs->map(fn ($l) => [
                'from_status' => $l->from_status,
                'to_status' => $l->to_status,
                'note' => $l->note,
                'actor' => $l->actor?->name,
                'created_at' => $l->created_at->toIso8601String(),
            ])->values()->all();
        }

        return $data;
    }

    /**
     * @param  iterable<int, Order>  $orders
     * @return list<array>
     */
    public static function collection(iterable $orders, bool $withTimeline = false, bool $withAdminLogs = false): array
    {
        return array_map(
            fn (Order $o) => self::make($o, $withTimeline, $withAdminLogs),
            is_array($orders) ? $orders : $orders->all()
        );
    }
}
