<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Facades\Log;

/**
 * Webhook tracking Biteship (event order.status / order.waybill_id / order.price).
 *
 * Verifikasi: Biteship tidak mengirim signature — URL memakai secret path
 * (sha256 token akun, potongan 32 karakter), pola sama dengan webhook Mayar.
 * Pemrosesan: event dicocokkan ke shipment lewat courier_waybill_id =
 * shipments.tracking_number; selain itu di-acknowledge tanpa efek.
 */
class BiteshipWebhook
{
    /** Status Biteship → status shipment Cap Bunga Matahari (skema shipments.status).
     *  Daftar lengkap: docs.biteship.com/en/docs/api/trackings/status. */
    private const STATUS_MAP = [
        'confirmed' => 'menunggu',
        'allocated' => 'menunggu',
        'pickingUp' => 'menunggu',
        'picked' => 'dikirim',
        'inTransit' => 'dalam_perjalanan',
        'droppingOff' => 'dalam_perjalanan',
        'delivered' => 'diterima',
        'returnInTransit' => 'terkendala',
        'onHold' => 'terkendala',
        'rejected' => 'terkendala',
        'courierNotFound' => 'terkendala',
        'returned' => 'terkendala',
        'cancelled' => 'terkendala',
        'disposed' => 'terkendala',
    ];

    /**
     * URL pelacakan publik untuk tombol "Lacak Pengiriman".
     * Deep link kurir yang terverifikasi; selain itu halaman cek resi
     * Biteship (menerima semua kurir).
     */
    public static function trackingUrl(?string $courier, ?string $waybill): ?string
    {
        if (! $waybill) {
            return null;
        }

        $code = strtolower(trim((string) $courier));

        return match (true) {
            str_contains($code, 'anteraja') => 'https://anteraja.id/tracking?awb='.urlencode($waybill),
            str_contains($code, 'tiki') => 'https://www.tiki.id/tracking?awb='.urlencode($waybill),
            default => 'https://biteship.com/en/order-tracking',
        };
    }

    /**
     * Halaman lacak Biteship untuk satu pengiriman.
     *
     * track.biteship.com hanya menerima *tracking id* (mis. YOgZAn2x…),
     * bukan nomor waybill (WYB-…) — sudah diverifikasi: nomor waybill
     * menghasilkan "Nomor Pesanan Tidak Ditemukan". Akun ber-token
     * biteship_test.* berada di mode testing, jadi tambahkan parameter
     * environment=development; akun produksi memakai halaman default.
     */
    public static function biteshipTrackingUrl(string $trackingId): string
    {
        $url = 'https://track.biteship.com/'.urlencode($trackingId);

        return str_starts_with((string) config('cbm.biteship.api_token'), 'biteship_test.')
            ? $url.'?environment=development'
            : $url;
    }

    /**
     * Segmen rahasia URL webhook. BITE_WEBHOOK_SECRET (tetap) diutamakan agar
     * URL yang didaftarkan di dashboard Biteship tidak berubah saat kunci API
     * diganti (testing -> production). Tanpa itu: sha256 kunci API. Tanpa
     * keduanya: kosong = webhook ditutup.
     */
    public static function secretPath(): string
    {
        $secret = (string) config('cbm.biteship.webhook_secret');
        if ($secret !== '') {
            return $secret;
        }

        $token = (string) config('cbm.biteship.api_token');

        return $token === '' ? '' : substr(hash('sha256', $token), 0, 32);
    }

    /**
     * @return array{received: bool, event: string, matched: bool, order_number?: string, status?: string, ignored?: bool}
     */
    public function handle(array $payload): array
    {
        $event = (string) ($payload['event'] ?? '');

        if (! in_array($event, ['order.status', 'order.waybill_id', 'order.price'], true)) {
            return ['received' => true, 'event' => $event, 'matched' => false, 'ignored' => true];
        }

        $waybill = trim((string) ($payload['courier_waybill_id'] ?? ''));
        $trackingId = trim((string) ($payload['courier_tracking_id'] ?? ''));
        $biteshipOrderId = trim((string) ($payload['order_id'] ?? ''));

        Log::info('biteship.webhook_incoming', [
            'event' => $event,
            'status' => $payload['status'] ?? null,
            'biteship_order_id' => $biteshipOrderId ?: null,
            'courier_waybill_id' => $waybill ?: null,
            'courier_tracking_id' => $trackingId ?: null,
        ]);

        $shipment = $this->findShipment($biteshipOrderId, $waybill, $trackingId);

        if (! $shipment?->order) {
            // Bukan pengiriman pesanan toko ini — tetap 200 agar Biteship
            // tidak menganggap endpoint gagal.
            return ['received' => true, 'event' => $event, 'matched' => false];
        }

        // Lengkapi tautan Biteship; resi yang baru terbit (atau berubah)
        // menggantikan nilai lama.
        $fill = [
            'biteship_order_id' => $shipment->biteship_order_id ?: ($biteshipOrderId ?: null),
            'biteship_tracking_id' => $shipment->biteship_tracking_id ?: ($trackingId ?: null),
        ];
        $newWaybill = $waybill !== '' && $waybill !== $shipment->tracking_number;
        if ($newWaybill) {
            $fill['tracking_number'] = $waybill;
        }
        $shipment->forceFill($fill)->save();
        if ($newWaybill) {
            $shipment->recordEvent('waybill', null, 'Resi '.$waybill);
        }

        // order.price: ongkos aktual (mis. berat ditimbang ulang kurir).
        if ($event === 'order.price') {
            $price = $payload['price'] ?? $payload['order_price'] ?? null;
            if (is_numeric($price)) {
                $shipment->update(['biteship_price' => (int) $price]);
            }
            Log::info('biteship.price_update', ['order_number' => $shipment->order->order_number, 'price' => $price]);
        }

        if ($event === 'order.status' && ($payload['status'] ?? '') !== '') {
            $raw = (string) $payload['status'];
            // Webhook aktual mengirim snake_case (in_transit, dropping_off),
            // dokumen memakai camelCase — simpan snake_case, petakan camelCase.
            $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $raw));
            $status = lcfirst(str_replace('_', '', ucwords($snake, '_')));
            $mapped = self::STATUS_MAP[$status] ?? null;

            $driver = trim((string) ($payload['courier_driver_name'] ?? ''));
            $shipment->recordEvent(
                $snake,
                $mapped,
                $driver !== '' ? 'Kurir: '.$driver : null,
                isset($payload['updated_at']) ? \Illuminate\Support\Carbon::parse($payload['updated_at']) : null,
            );

            if ($mapped !== null && $mapped !== $shipment->status) {
                $this->applyStatus($shipment, $shipment->order, $mapped, $status);
            }
        }

        return [
            'received' => true,
            'event' => $event,
            'matched' => true,
            'order_number' => $shipment->order->order_number,
            'status' => $shipment->fresh()->status,
        ];
    }

    /** Cocokkan pengiriman: id pesanan Biteship, resi, lalu tracking id. */
    private function findShipment(string $biteshipOrderId, string $waybill, string $trackingId): ?Shipment
    {
        $query = Shipment::query()->with('order');

        if ($biteshipOrderId !== '' && ($s = (clone $query)->where('biteship_order_id', $biteshipOrderId)->first())) {
            return $s;
        }
        if ($waybill !== '' && ($s = (clone $query)->where('tracking_number', $waybill)->first())) {
            return $s;
        }
        if ($trackingId !== '') {
            return (clone $query)->where('biteship_tracking_id', $trackingId)
                ->orWhere('tracking_number', $trackingId)
                ->first();
        }

        return null;
    }

    private function applyStatus(Shipment $shipment, Order $order, string $mapped, string $biteshipStatus): void
    {
        $update = ['status' => $mapped];

        if ($mapped === 'dikirim' && $shipment->shipped_at === null) {
            $update['shipped_at'] = now();
        }

        if ($mapped === 'diterima' && $shipment->delivered_at === null) {
            $update['delivered_at'] = now();
        }

        $shipment->update($update);

        // Kurir sudah mengambil paket (picked / dalam perjalanan) → pesanan
        // naik dari "Menunggu Dijemput" (diproses) ke "Dikirim".
        if (in_array($mapped, ['dikirim', 'dalam_perjalanan'], true) && $order->status === 'diproses') {
            app(OrderService::class)->transition(
                $order,
                'dikirim',
                null,
                'Kurir sudah menjemput paket (update tracking Biteship: '.$biteshipStatus.').'
            );
        }

        // Pengiriman dibatalkan dari dashboard Biteship sebelum paket
        // diambil (dibayar/diproses) → pesanan ikut dibatalkan (stok
        // dikembalikan otomatis oleh OrderService).
        if ($biteshipStatus === 'cancelled' && in_array($order->status, ['dibayar', 'diproses'], true)) {
            app(OrderService::class)->transition(
                $order,
                'dibatalkan',
                null,
                'Pengiriman dibatalkan dari dashboard Biteship.'
            );
        }

        // Paket dikembalikan ke pengirim setelah terkirim → retur
        // (dikirim → dikembalikan; stok kembali oleh OrderService).
        if ($biteshipStatus === 'returned' && $order->status === 'dikirim') {
            app(OrderService::class)->transition(
                $order,
                'dikembalikan',
                null,
                'Paket dikembalikan kurir (update tracking Biteship: '.$biteshipStatus.').'
            );
        }

        // Paket diterima → pesanan bisa ditutup (transisi sah: dikirim → selesai).
        if ($mapped === 'diterima' && $order->status === 'dikirim') {
            app(OrderService::class)->transition(
                $order,
                'selesai',
                null,
                'Paket diterima pelanggan (update tracking Biteship: '.$biteshipStatus.').'
            );
        }

        Log::info('biteship.status_update', [
            'order_number' => $order->order_number,
            'biteship_status' => $biteshipStatus,
            'shipment_status' => $mapped,
        ]);
    }
}
