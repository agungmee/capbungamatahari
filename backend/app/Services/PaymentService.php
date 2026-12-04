<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * Gateway pembayaran: manual (transfer bank toko) & midtrans (Snap).
 * Webhook: verifikasi signature SHA512 + idempoten.
 */
class PaymentService
{
    public function __construct(private readonly OrderService $orders) {}

    public function gateway(): string
    {
        return config('cbm.payment_gateway', 'manual');
    }

    /**
     * Tandai pembayaran sukses (dipakai simulate-payment & webhook).
     * Idempoten: order sudah dibayar+ → return false (tidak diulang).
     */
    public function markPaid(
        Order $order,
        string $gateway,
        ?string $transactionId = null,
        array $payload = [],
        ?int $actorId = null,
        ?string $note = null,
    ): bool
    {
        if (in_array($order->status, ['dibayar', 'diproses', 'dikirim', 'selesai'], true)) {
            return false;
        }

        if (! $order->canTransitionTo('dibayar')) {
            return false;
        }

        $this->orders->transition($order, 'dibayar', $actorId, $note ?? 'Pembayaran diterima via '.$gateway.'.');

        $paymentUpdate = [
            'gateway' => $gateway,
            'status' => 'success',
            'paid_at' => now(),
        ];

        // Transaction id hanya ditulis bila diberikan — untuk Mayar, id payment
        // link (gateway_transaction_id) wajib bertahan agar retry webhook tetap
        // cocok; id transaksi Mayar tersimpan di raw_payload.
        if ($transactionId !== null) {
            $paymentUpdate['gateway_transaction_id'] = $transactionId;
        }

        Payment::where('order_id', $order->id)->update($paymentUpdate);

        if ($payload !== []) {
            Payment::where('order_id', $order->id)->update(['raw_payload' => $payload]);
        }

        // Notifikasi via queue (database driver)
        Queue::push(new \App\Jobs\SendOrderNotification($order->id, 'order_paid'));

        Log::info('payment.paid', [
            'order_number' => $order->order_number,
            'gateway' => $gateway,
            'transaction_id' => $transactionId,
        ]);

        return true;
    }

    /**
     * Verifikasi signature Midtrans: SHA512(order_id + status_code + gross_amount + server_key).
     */
    public function verifyMidtransSignature(array $payload): bool
    {
        $serverKey = (string) config('cbm.midtrans.server_key');
        if ($serverKey === '' || ! isset($payload['signature_key'])) {
            return false;
        }

        // Midtrans memakai SHA512(order_id + status_code + gross_amount + server_key)
        $expected = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$serverKey);

        return hash_equals($expected, (string) $payload['signature_key']);
    }

    /**
     * Transaksi Snap Midtrans (butuh MIDTRANS_SERVER_KEY terisi).
     *
     * @return array{token: string, redirect_url: string}|null
     */
    public function createSnapTransaction(Order $order): ?array
    {
        $serverKey = config('cbm.midtrans.server_key');
        if (! $serverKey) {
            return null;
        }

        $baseUrl = config('cbm.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';

        try {
            $response = \Illuminate\Support\Facades\Http::withBasicAuth($serverKey, '')
                ->post($baseUrl.'/snap/v1/transactions', [
                    'transaction_details' => [
                        'order_id' => $order->order_number,
                        'gross_amount' => $order->total,
                    ],
                    'customer_details' => [
                        'first_name' => $order->address_snapshot['recipient'] ?? 'Pelanggan',
                        'email' => $order->user?->email ?? null,
                        'phone' => $order->address_snapshot['phone'] ?? null,
                    ],
                    'expiry' => ['unit' => 'minutes', 'duration' => config('cbm.reserve_minutes', 60)],
                ]);

            if ($response->ok()) {
                return [
                    'token' => $response->json('token'),
                    'redirect_url' => $response->json('redirect_url'),
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('midtrans.snap_failed', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Payment link Mayar untuk satu order (POST /hl/v2/products/payment-link/create).
     * Id Mayar disimpan sebagai gateway_transaction_id — dipakai mencocokkan webhook.
     *
     * @return array{id: string, link: string}|null null bila API gagal
     */
    public function createMayarLink(Order $order): ?array
    {
        $key = (string) config('cbm.mayar.api_key');
        if ($key === '') {
            return null;
        }

        $baseUrl = rtrim((string) config('cbm.mayar.base_url', 'https://api.mayar.id'), '/');
        $ttl = (int) config('cbm.mayar.checkout_ttl_minutes', 60);

        try {
            $response = \Illuminate\Support\Facades\Http::withToken($key)
                ->timeout(20)
                ->post($baseUrl.'/hl/v2/products/payment-link/create', [
                    'name' => 'Pesanan '.$order->order_number,
                    'description' => $this->mayarDescription($order),
                    'amount' => $order->total,
                    'redirectUrl' => url('/pembayaran/'.$order->order_number),
                    // Mayar membatasi expiredAt & notes maksimal 24 karakter.
                    // Notes = nomor pesanan saja (20 karakter) — dipakai
                    // mencocokkan transaksi di dashboard Mayar.
                    'notes' => $order->order_number,
                    // expiredAt harus format UTC "YYYY-MM-DDTHH:mm:ss.sssZ".
                    'expiredAt' => now()->addMinutes($ttl)->utc()->format('Y-m-d\TH:i:s.v\Z'),
                ]);

            $id = $response->json('data.id');
            $link = $response->json('data.link');

            if (! $response->ok() || ! $id || ! $link) {
                Log::warning('mayar.link_failed', [
                    'order_number' => $order->order_number,
                    'status' => $response->status(),
                    'body' => \Illuminate\Support\Str::limit($response->body(), 400),
                ]);

                return null;
            }

            return ['id' => (string) $id, 'link' => (string) $link];
        } catch (\Throwable $e) {
            Log::warning('mayar.link_exception', [
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Siapkan pembayaran Mayar untuk order: buat payment link, lalu simpan
     * id link (pencocokan webhook) + URL checkout ke baris payments.
     */
    public function provisionMayar(Order $order): bool
    {
        $link = $this->createMayarLink($order);

        if (! $link) {
            return false;
        }

        Payment::where('order_id', $order->id)->update([
            'gateway' => 'mayar',
            'gateway_transaction_id' => $link['id'],
            'raw_payload' => json_encode(['checkout_url' => $link['link'], 'link_id' => $link['id']]),
        ]);

        return true;
    }

    /**
     * Cocokkan webhook Mayar dengan order.
     * Mayar TIDAK mengirim signature → keamanan dijaga lewat dua verifikasi:
     * 1. data.productId harus sama dengan id payment link yang kita buat (UUID acak dari Mayar),
     * 2. data.amount harus sama persis dengan total order.
     *
     * @return array{order: Order, paid: bool, event: string}|null null bila tidak valid
     */
    public function resolveMayarWebhook(array $payload): ?array
    {
        $event = (string) ($payload['event'] ?? '');
        $data = $payload['data'] ?? [];

        if ($event !== 'payment.received' || ! is_array($data)) {
            return ['event' => $event, 'order' => null, 'paid' => false, 'ignored' => true];
        }

        $productId = (string) ($data['productId'] ?? '');

        if ($productId === '') {
            return null;
        }

        $payment = Payment::where('gateway', 'mayar')
            ->where('gateway_transaction_id', $productId)
            ->with('order')
            ->first();

        if (! $payment?->order) {
            return null;
        }

        // Nominal wajib cocok — tolak webhook dengan jumlah berbeda.
        if ((int) ($data['amount'] ?? -1) !== (int) $payment->order->total) {
            Log::warning('mayar.amount_mismatch', [
                'order_number' => $payment->order->order_number,
                'payload_amount' => $data['amount'] ?? null,
                'order_total' => $payment->order->total,
            ]);

            return null;
        }

        return ['order' => $payment->order, 'paid' => (bool) ($data['status'] ?? true), 'event' => $event];
    }

    private function mayarDescription(Order $order): string
    {
        $items = $order->items()
            ->with('variant.product:id,name')
            ->get()
            ->map(fn ($item) => $item->variant?->product?->name.' ('.$item->variant?->size.') x'.$item->quantity)
            ->implode(', ');

        $recipient = $order->address_snapshot['recipient'] ?? '';

        return trim('Cap Bunga Matahari — '.$items.($recipient !== '' ? ' — penerima: '.$recipient : ''));
    }
}
