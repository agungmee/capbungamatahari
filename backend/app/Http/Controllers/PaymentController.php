<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PaymentController extends Controller
{
    use RespondsJson;

    public function __construct(private readonly PaymentService $payments) {}

    /**
     * GET /orders/{orderNumber} — publik dengan ownership check.
     * Diizinkan bila pemiliknya user pada token Bearer ATAU tamu dengan
     * X-Cart-Token yang sama (untuk halaman instruksi pembayaran).
     */
    public function show(Request $request, string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)
            ->with(['items', 'payment', 'statusLogs', 'shipment'])
            ->firstOrFail();

        $user = $request->user();
        $owns = ($user && $order->user_id === $user->id)
            || ($order->guest_token && $order->guest_token === $request->header('X-Cart-Token'));

        if (! $owns) {
            return $this->fail('Pesanan tidak ditemukan.', 404);
        }

        return $this->ok(['order' => OrderResource::make($order, true)]);
    }

    /**
     * POST /orders/{orderNumber}/payment-proof — pelanggan mengunggah bukti
     * transfer BCA / QRIS (multipart: file, sender_name?). Ownership sama
     * dengan show(). Bukti tersimpan privat; status → menunggu verifikasi.
     */
    public function uploadProof(Request $request, string $orderNumber, \App\Services\ManualPayment $manual)
    {
        $order = Order::where('order_number', $orderNumber)->with('payment')->firstOrFail();

        $user = $request->user();
        $owns = ($user && $order->user_id === $user->id)
            || ($order->guest_token && $order->guest_token === $request->header('X-Cart-Token'));

        if (! $owns) {
            return $this->fail('Pesanan tidak ditemukan.', 404);
        }

        if (! \App\Services\ManualPayment::isManual($order->payment_method)) {
            return $this->fail('Metode pembayaran pesanan ini tidak memakai bukti transfer.', 422);
        }

        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif,pdf', 'max:5120'],
            'sender_name' => ['nullable', 'string', 'max:100'],
        ], [
            'file.required' => 'Pilih foto/berkas bukti pembayaran.',
            'file.mimes' => 'Bukti harus berupa gambar (JPG, PNG, WEBP, HEIC) atau PDF.',
            'file.max' => 'Ukuran bukti maksimal 5 MB.',
        ]);

        try {
            $manual->attachProof($order, $data['file'], $data['sender_name'] ?? null);
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        return $this->ok(['order' => OrderResource::make($order->fresh(['items', 'payment', 'statusLogs', 'shipment']))]);
    }

    /**
     * POST /orders/{orderNumber}/simulate-payment — hanya non-production.
     */
    public function simulate(Request $request, string $orderNumber)
    {
        if (app()->environment('production')) {
            return $this->fail('Endpoint simulasi tidak tersedia di produksi.', 404);
        }

        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $user = $request->user();
        $owns = ($user && $order->user_id === $user->id)
            || ($order->guest_token && $order->guest_token === $request->header('X-Cart-Token'));

        if (! $owns) {
            return $this->fail('Pesanan tidak ditemukan.', 404);
        }

        $changed = $this->payments->markPaid($order, 'manual_simulation', null, ['simulated' => true]);

        if (! $changed) {
            return $this->fail('Pembayaran sudah diproses sebelumnya.', 409);
        }

        return $this->ok(['order' => OrderResource::make($order->fresh(['items', 'payment', 'statusLogs', 'shipment']))]);
    }

    /**
     * POST /webhooks/payment/{gateway} — verifikasi signature + idempoten.
     * (Mayar punya jalur sendiri: webhookMayar, dengan secret path.)
     */
    public function webhook(Request $request, string $gateway)
    {
        if (! in_array($gateway, ['midtrans', 'manual'], true)) {
            return $this->fail('Gateway tidak dikenal.', 404);
        }

        $payload = $request->all();

        if ($gateway === 'midtrans') {
            if (! $this->payments->verifyMidtransSignature($payload)) {
                return $this->fail('Signature tidak valid.', 401);
            }

            $order = Order::where('order_number', $payload['order_id'] ?? '')->first();
            if (! $order) {
                return $this->fail('Order tidak ditemukan.', 404);
            }

            $status = $payload['transaction_status'] ?? '';

            if (in_array($status, ['capture', 'settlement'], true)) {
                $changed = $this->payments->markPaid(
                    $order,
                    'midtrans',
                    $payload['transaction_id'] ?? null,
                    $payload
                );

                return $this->ok([
                    'received' => true,
                    'order_number' => $order->order_number,
                    'status' => $order->fresh()->status,
                    'idempotent' => ! $changed,
                ]);
            }

            if (in_array($status, ['deny', 'cancel', 'expire'], true) && $order->canTransitionTo('dibatalkan')) {
                app(\App\Services\OrderService::class)
                    ->transition($order, 'dibatalkan', null, 'Pembayaran '.($status).' via Midtrans.');
            }

            return $this->ok([
                'received' => true,
                'order_number' => $order->order_number,
                'status' => $order->fresh()->status,
                'idempotent' => false,
            ]);
        }

        // Gateway manual: menerima konfirmasi internal (order_number)
        $order = Order::where('order_number', $payload['order_number'] ?? '')->first();

        if (! $order) {
            return $this->fail('Order tidak ditemukan.', 404);
        }

        $changed = $this->payments->markPaid($order, 'manual', $payload['reference'] ?? null, $payload);

        return $this->ok([
            'received' => true,
            'order_number' => $order->order_number,
            'status' => $order->fresh()->status,
            'idempotent' => ! $changed,
        ]);
    }

    /**
     * POST /webhooks/payment/mayar/{secret} — lapisan verifikasi pertama:
     * Mayar tidak mengirim signature, jadi URL membawa secret (MAYAR_WEB_TOKEN).
     * Lanjutannya: kecocokan productId (id payment link) + nominal persis.
     */
    public function webhookMayar(Request $request, string $secret)
    {
        $expected = (string) config('cbm.mayar.web_token');

        if ($expected === '' || ! hash_equals($expected, $secret)) {
            return $this->fail('Webhook tidak valid.', 401);
        }

        $resolved = $this->payments->resolveMayarWebhook($request->all());

        if (! $resolved) {
            return $this->fail('Webhook tidak valid.', 401);
        }

        if (empty($resolved['ignored']) && $resolved['paid']) {
            $order = $resolved['order'];
            // Transaction id tidak dikirim: id payment link di payments
            // harus bertahan agar retry webhook tetap idempoten.
            $changed = $this->payments->markPaid($order, 'mayar', null, $request->all());

            return $this->ok([
                'received' => true,
                'event' => $resolved['event'],
                'order_number' => $order->order_number,
                'status' => $order->fresh()->status,
                'idempotent' => ! $changed,
            ]);
        }

        return $this->ok([
            'received' => true,
            'event' => $resolved['event'],
            'ignored' => true,
        ]);
    }

    /**
     * GET /payment/qris — gambar QRIS toko dari lokasi terkunci di server.
     * 404 bila belum dipasang atau sidik jari tidak cocok (file diubah).
     */
    public function qris()
    {
        $path = \App\Services\ManualPayment::verifiedQrisPath();

        if ($path === null) {
            return $this->fail('QRIS tidak tersedia.', 404);
        }

        return response()->file($path, [
            'Content-Type' => mime_content_type($path) ?: 'image/jpeg',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
