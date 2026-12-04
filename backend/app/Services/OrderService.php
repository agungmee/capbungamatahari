<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\VoucherUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lifecycle order: checkout, transisi status (validasi kontrak), pembayaran sukses.
 */
class OrderService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly VoucherService $vouchers,
    ) {}

    /**
     * Buat order dari cart + reserve stok dalam satu transaksi.
     *
     * @param  array{label: string, recipient: string, phone: string, province: string, city: string, district: string, postal_code: string, detail: string}  $address
     * @param  array{courier: string, service: string, cost: int, etd_days: int}  $shipping
     * @param  list<array{variant_id: int, quantity: int, unit_price: int, product_name: string, image: string|null, sku: string, color: string, size: string, subtotal: int, weight_gram: int}>  $lineItems
     */
    public function createFromCart(
        ?int $userId,
        ?string $guestToken,
        array $address,
        array $shipping,
        string $paymentMethod,
        array $lineItems,
        ?string $voucherCode,
        ?string $notes,
        int $subtotal,
        int $discount,
    ): Order {
        return DB::transaction(function () use (
            $userId, $guestToken, $address, $shipping, $paymentMethod, $lineItems,
            $voucherCode, $notes, $subtotal, $discount
        ) {
            $order = Order::create([
                'order_number' => self::generateOrderNumber(),
                'user_id' => $userId,
                'guest_token' => $guestToken,
                'status' => Order::STATUS_AWAITING,
                'subtotal' => $subtotal,
                'shipping_cost' => $shipping['cost'],
                'discount' => $discount,
                'total' => max(0, $subtotal - $discount + $shipping['cost']),
                'payment_method' => $paymentMethod,
                'address_snapshot' => $address,
                'shipping_snapshot' => $shipping,
                'voucher_code' => $voucherCode,
                'notes' => $notes,
                'expires_at' => ManualPayment::isManual($paymentMethod)
                    ? now()->addHours((int) config('cbm.manual_payment_hours', 24))
                    : now()->addMinutes(config('cbm.reserve_minutes', 60)),
            ]);

            foreach ($lineItems as $line) {
                $order->items()->create([
                    'variant_id' => $line['variant_id'],
                    'product_name_snapshot' => $line['product_name'],
                    'image' => $line['image'],
                    'sku' => $line['sku'],
                    'color' => $line['color'],
                    'size' => $line['size'],
                    'unit_price' => $line['unit_price'],
                    'quantity' => $line['quantity'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            // Reserve stok (melempar DomainException → rollback otomatis → 409)
            $this->stock->reserve($order, collect($lineItems)
                ->map(fn ($l) => ['variant_id' => $l['variant_id'], 'quantity' => $l['quantity']])
                ->all());

            // Manual (BCA/QRIS): kode referensi + kode unik di nominal transfer.
            $manual = ManualPayment::isManual($paymentMethod);
            $uniqueCode = $manual ? ManualPayment::pickUniqueCode($order->total) : 0;

            Payment::create([
                'order_id' => $order->id,
                'gateway' => $manual ? 'manual' : config('cbm.payment_gateway', 'manual'),
                'status' => Payment::STATUS_PENDING,
                'amount' => $order->total + $uniqueCode,
                'unique_code' => $uniqueCode,
                'payment_code' => $manual ? ManualPayment::generatePaymentCode() : null,
            ]);

            $this->logStatus($order, null, Order::STATUS_AWAITING, $userId, 'Pesanan dibuat, menunggu pembayaran.');

            if ($voucherCode) {
                $voucher = $this->vouchers->evaluate($voucherCode, $subtotal, $userId);
                if ($voucher) {
                    VoucherUsage::create([
                        'voucher_id' => $voucher['voucher']->id,
                        'user_id' => $userId,
                        'order_id' => $order->id,
                        'used_at' => now(),
                        'discount' => $discount,
                    ]);
                }
            }

            return $order->fresh(['items', 'payment']);
        });
    }

    /**
     * Validasi + eksekusi transisi status. Throw \DomainException bila tidak sah.
     */
    public function transition(Order $order, string $to, ?int $actorId, ?string $note): Order
    {
        if ($to === $order->status) {
            return $order;
        }

        if (! $order->canTransitionTo($to)) {
            throw new \DomainException(
                'Transisi status tidak sah: '.$order->status.' → '.$to.'.'
            );
        }

        return DB::transaction(function () use ($order, $to, $actorId, $note) {
            $from = $order->status;

            // Aksi stok mengikuti transisi
            if ($to === 'dibayar' && $from === 'menunggu_pembayaran') {
                $this->stock->deductPermanently($order);
            }
            if (in_array($to, ['kedaluwarsa', 'dibatalkan'], true) && $from === 'menunggu_pembayaran') {
                $this->stock->releaseReserved($order);
            }
            if ($to === 'dibatalkan' && in_array($from, ['dibayar', 'diproses'], true)) {
                $this->stock->restock($order, 'Pembatalan pesanan '.$order->order_number);
            }
            if ($to === 'dikembalikan' && in_array($from, ['dikirim', 'selesai'], true)) {
                $this->stock->restock($order, 'Pengembalian pesanan '.$order->order_number);
            }

            $order->update(['status' => $to]);
            $this->logStatus($order, $from, $to, $actorId, $note);

            // Katalog (urutan terpopuler/stok kartu) ikut kadaluarsa
            CatalogCache::flushCatalog();

            if ($to === 'dibayar') {
                $order->payments()->update([
                    'status' => 'success',
                    'paid_at' => now(),
                ]);
            }

            return $order->refresh();
        });
    }

    public function logStatus(Order $order, ?string $from, string $to, ?int $actorId, ?string $note): OrderStatusLog
    {
        return OrderStatusLog::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actorId,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    public static function generateOrderNumber(): string
    {
        do {
            $number = 'CBM-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }
}
