<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\BiteshipBooking;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminOrderController extends Controller
{
    use RespondsJson;

    public function __construct(
        private readonly OrderService $orders,
        private readonly BiteshipBooking $booking,
    ) {}

    public function index(Request $request)
    {
        $query = Order::with(['items', 'shipment', 'payment', 'statusLogs'])->latest('created_at');

        if ($request->filled('status')) {
            // Beberapa status dipisah koma (tab "Dibatalkan" = dibatalkan +
            // kedaluwarsa) — satu nilai tetap perilaku lama.
            $statuses = array_values(array_filter(array_map('trim', explode(',', (string) $request->string('status')))));
            if ($statuses !== []) {
                $query->whereIn('status', $statuses);
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->string('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->string('date_to'));
        }
        if ($request->filled('payment')) {
            $query->where('payment_method', $request->string('payment'));
        }
        // Tab "Perlu Verifikasi": bukti pembayaran manual sudah diunggah.
        if ($request->filled('payment_status')) {
            $query->whereHas('payment', fn ($q) => $q->where('status', $request->string('payment_status')));
        }
        if ($request->filled('courier')) {
            $query->whereRaw("shipping_snapshot->>'courier' ILIKE ?", ['%'.$request->string('courier').'%']);
        }

        [$items, $paginator] = [null, $query->paginate(max(1, min($request->integer('per_page', 20), 100)))];

        return $this->paginated(
            OrderResource::collection($paginator->items(), false),
            $paginator
        );
    }

    /**
     * GET /admin/orders/counts — jumlah pesanan per tab status
     * (badge penghitung di halaman Pesanan).
     */
    public function counts()
    {
        $rows = Order::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $awaitingVerification = Order::where('status', Order::STATUS_AWAITING)
            ->whereHas('payment', fn ($q) => $q->where('status', \App\Models\Payment::STATUS_AWAITING_VERIFICATION))
            ->count();

        return $this->ok([
            'perlu_verifikasi' => $awaitingVerification,
            'menunggu_pembayaran' => (int) $rows->get('menunggu_pembayaran', 0),
            'dibayar' => (int) $rows->get('dibayar', 0),
            // "Menunggu Dijemput" = pesanan yang sedang diproses (disiapkan
            // menunggu kurir menjemput).
            'diproses' => (int) $rows->get('diproses', 0),
            'dikirim' => (int) $rows->get('dikirim', 0),
            'selesai' => (int) $rows->get('selesai', 0),
            'dibatalkan' => (int) $rows->get('dibatalkan', 0) + (int) $rows->get('kedaluwarsa', 0),
        ]);
    }

    /**
     * GET /admin/orders/{id}/payment-proof — berkas bukti pembayaran (privat).
     * Admin memuatnya lewat fetch ber-Bearer lalu menampilkan sebagai blob.
     */
    public function paymentProof(int $id)
    {
        $order = Order::with('payment')->findOrFail($id);
        $path = $order->payment?->proof_path;
        $disk = \Illuminate\Support\Facades\Storage::disk(\App\Services\ManualPayment::PROOF_DISK);

        if (! $path || ! $disk->exists($path)) {
            return $this->fail('Bukti pembayaran tidak ditemukan.', 404);
        }

        return $disk->response($path, basename($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * POST /admin/orders/{id}/payment/verify {decision: approve|reject, note?}
     * approve → pesanan Dibayar (stok tetap ter-reserve, notifikasi terkirim);
     * reject  → pelanggan diminta unggah ulang (alasan wajib, tampil di toko).
     */
    public function verifyPayment(Request $request, int $id, \App\Services\ManualPayment $manual)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500', 'required_if:decision,reject'],
        ], [
            'note.required_if' => 'Tulis alasan penolakan agar pelanggan tahu yang perlu diperbaiki.',
        ]);

        $order = Order::with('payment')->findOrFail($id);

        try {
            if ($data['decision'] === 'approve') {
                $manual->approve($order, $request->user()->id, $data['note'] ?? null);
            } else {
                $manual->reject($order, $request->user()->id, $data['note']);
            }
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        $order = Order::with(['items', 'shipment', 'payment', 'statusLogs.actor'])->findOrFail($id);

        return $this->ok(OrderResource::make($order, true, true));
    }

    public function show(int $id)
    {
        $order = Order::with(['items', 'shipment', 'payment', 'statusLogs.actor'])->findOrFail($id);

        return $this->ok(OrderResource::make($order, true, true));
    }

    /**
     * POST /admin/orders/{id}/process — satu-satunya aksi manual yang tersisa.
     *
     * Pesanan berstatus Dibayar diproses sekaligus pengiriman dipesan otomatis
     * di Biteship: resi (waybill), id pesanan, dan tracking id terisi sendiri,
     * pesanan masuk "Menunggu Dijemput". Setelah itu webhook Biteship yang
     * menuntutnya tanpa intervensi admin: kurir menjemput (picked) → Dikirim,
     * paket sampai (delivered) → Selesai.
     */
    public function process(Request $request, int $id)
    {
        $order = Order::with(['items.variant', 'shipment', 'payment', 'statusLogs'])->findOrFail($id);

        if ($order->status !== 'dibayar') {
            return $this->fail('Hanya pesanan berstatus Sudah Dibayar yang dapat diproses.', 422);
        }

        if ($order->shipment) {
            return $this->fail('Pesanan sudah memiliki pengiriman dan resi.', 422);
        }

        try {
            $booking = $this->booking->bookForOrder($order);
        } catch (\RuntimeException $e) {
            return $this->fail('Booking pengiriman gagal: '.$e->getMessage(), 422);
        }

        $shipment = Shipment::create([
            'order_id' => $order->id,
            'courier' => (string) ($order->shipping_snapshot['courier'] ?? ''),
            'service' => (string) ($order->shipping_snapshot['service'] ?? ''),
            'courier_code' => $booking['courier_code'],
            'service_code' => $booking['service_code'],
            'tracking_number' => $booking['waybill_id'] !== '' ? $booking['waybill_id'] : null,
            'biteship_order_id' => $booking['biteship_order_id'],
            'biteship_tracking_id' => $booking['tracking_id'] !== '' ? $booking['tracking_id'] : null,
            'biteship_price' => $booking['price'],
            'status' => 'menunggu',
        ]);
        $shipment->recordEvent($booking['status'] ?: 'confirmed', 'menunggu', 'Kurir dipesan lewat Biteship.');
        if ($booking['waybill_id'] !== '') {
            $shipment->recordEvent('waybill', null, 'Resi '.$booking['waybill_id']);
        }

        try {
            $this->orders->transition(
                $order,
                'diproses',
                $request->user()->id,
                $booking['waybill_id'] !== ''
                    ? 'Diproses otomatis; pengiriman dibooking di Biteship (resi '.$booking['waybill_id'].').'
                    : 'Diproses otomatis; pengiriman dibooking di Biteship (resi menyusul saat kurir menjemput).'
            );
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        return $this->ok(OrderResource::make(
            $order->fresh(['items', 'shipment', 'payment', 'statusLogs']),
            true,
            true
        ));
    }
}
