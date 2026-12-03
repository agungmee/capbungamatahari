<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\ShippingRate;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * 21 pesanan contoh tersebar 7 hari terakhir dengan status bervariasi
 * (menunggu_pembayaran, kedaluwarsa, dibayar, diproses, dikirim, selesai,
 * dibatalkan) plus ekstensi penuh: items (snapshot), payments, shipments,
 * order_status_logs, stock_movements, dan voucher_usages.
 *
 * Konsistensi stok WAJIB dipenuhi:
 * - menunggu_pembayaran      -> reserved_stock += qty
 * - dibayar/diproses/dikirim/selesai -> stock -= qty (potong permanen, ada stock_movement)
 * - dibatalkan/kedaluwarsa   -> netral (reserved dilepas, stok tidak berkurang)
 */
class OrderSeeder extends Seeder
{
    /** Kurir berbeda untuk snapshot & tracking number. */
    private const COURIERS = [
        ['courier' => 'JNE', 'service' => 'REG', 'prefix' => 'JNE'],
        ['courier' => 'J&T', 'service' => 'EZ', 'prefix' => 'JNT'],
        ['courier' => 'SiCepat', 'service' => 'ECO', 'prefix' => 'SCP'],
    ];

    private const PAYMENT_METHODS = [
        'transfer_bca', 'transfer_mandiri', 'transfer_bni', 'transfer_bri',
        'ewallet_gopay', 'ewallet_ovo', 'qris',
    ];

    /** @var array<int, int> sisa stok yang tersedia untuk dialokasikan pesanan */
    private array $remaining = [];

    /** @var list<ProductVariant> */
    private array $pool = [];

    private int $poolPointer = 0;

    private ?User $gudang = null;

    private ?User $cs = null;

    public function run(): void
    {
        mt_srand(20261013); // pemilihan varian deterministik antar-run

        $this->gudang = User::where('email', 'gudang@cbm.example')->firstOrFail();
        $this->cs = User::where('email', 'cs@cbm.example')->firstOrFail();

        $siti = User::where('email', 'siti.rahayu@example.com')->firstOrFail();
        $dimas = User::where('email', 'dimas.pratama@example.com')->firstOrFail();
        $vouchers = [
            'HEMAT10' => Voucher::where('code', 'HEMAT10')->firstOrFail(),
            'ONGKIRGRATIS' => Voucher::where('code', 'ONGKIRGRATIS')->firstOrFail(),
            'BARU15' => Voucher::where('code', 'BARU15')->firstOrFail(),
        ];

        $this->buildPool();

        // [daysAgo, status, customer, itemCount, paymentMethod, courierIdx, voucherCode|null, note|null]
        $plans = [
            [6.80, 'kedaluwarsa', $siti, 1, 'transfer_bca', 0, null, null],
            [6.20, 'selesai', $dimas, 2, 'qris', 0, null, null],
            [5.50, 'selesai', $siti, 2, 'transfer_mandiri', 1, 'HEMAT10', 'Mohon dibungkus rapi, ini untuk hantaran keluarga.'],
            [5.10, 'dibatalkan', $dimas, 1, 'transfer_bri', 0, null, 'Berubah pikiran, pesanan dibatalkan sebelum dibayar.'],
            [4.60, 'dibayar', $dimas, 1, 'ewallet_gopay', 1, null, null],
            [4.20, 'selesai', $siti, 3, 'transfer_bca', 2, null, null],
            [3.80, 'dikirim', $dimas, 2, 'qris', 0, null, 'Tolong titip di pos satpam bila tidak ada orang rumah.'],
            [3.40, 'kedaluwarsa', $siti, 1, 'ewallet_ovo', 1, null, null],
            [3.00, 'selesai', $dimas, 2, 'transfer_mandiri', 2, 'BARU15', null],
            [2.60, 'dibatalkan', $siti, 2, 'transfer_bni', 0, null, 'Ada stok di dapur, pesanan dibatalkan dulu.'],
            [2.20, 'diproses', $dimas, 2, 'transfer_bca', 1, null, null],
            [1.80, 'dikirim', $siti, 1, 'qris', 1, null, null],
            [1.40, 'dibayar', $siti, 2, 'transfer_mandiri', 2, 'ONGKIRGRATIS', null],
            [1.10, 'selesai', $dimas, 2, 'transfer_bri', 0, null, null],
            [0.90, 'diproses', $siti, 1, 'ewallet_gopay', 1, null, null],
            [0.70, 'dikirim', $dimas, 2, 'transfer_bca', 2, null, null],
            [0.50, 'dibayar', $dimas, 2, 'qris', 0, 'HEMAT10', null],
            [0.35, 'selesai', $siti, 1, 'transfer_bca', 2, null, 'Kirim sore hari, saya pulang kerja jam lima.'],
            [0.25, 'dikirim', $siti, 2, 'ewallet_ovo', 0, null, null],
            [25 / 60 / 24, 'menunggu_pembayaran', $dimas, 1, 'qris', 1, null, null],
            [8 / 60 / 24, 'menunggu_pembayaran', $siti, 2, 'transfer_mandiri', 0, null, null],
        ];

        $seq = 0;
        foreach ($plans as $plan) {
            [$daysAgo, $status, $customer, $itemCount, $method, $courierIdx, $voucherCode, $note] = $plan;
            $createdAt = now()->subSeconds((int) round($daysAgo * 86400));

            $lines = $this->pickLines($itemCount);
            $subtotal = $lines['subtotal'];

            $address = $customer->addresses()->orderByDesc('is_default')->firstOrFail();
            $shippingRate = ShippingRate::where('courier', self::COURIERS[$courierIdx]['courier'])
                ->where('service', self::COURIERS[$courierIdx]['service'])
                ->firstOrFail();
            $shippingCost = $shippingRate->costFor($lines['weight']);

            $voucher = null;
            $discount = 0;
            if ($voucherCode !== null && $vouchers[$voucherCode] !== null) {
                $voucher = $vouchers[$voucherCode];
                // naikkan qty baris terakhir agar min_spend terpenuhi
                while ($subtotal < $voucher->min_spend && $this->bumpLastLine($lines)) {
                    $subtotal = $lines['subtotal'];
                }
                $shippingCost = $shippingRate->costFor($lines['weight']);
                $discount = $this->discountFor($voucher, $subtotal, $shippingCost);
            }

            $seq++;
            $orderNumber = sprintf('CBM-%s-%04d', $createdAt->format('Ymd'), $seq);

            $expiresAt = in_array($status, ['menunggu_pembayaran', 'kedaluwarsa', 'dibatalkan'], true)
                ? $createdAt->copy()->addMinutes(60)
                : null;

            $order = new Order([
                'order_number' => $orderNumber,
                'user_id' => $customer->id,
                'status' => $status,
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'discount' => $discount,
                'total' => max(0, $subtotal + $shippingCost - $discount),
                'payment_method' => $method,
                'address_snapshot' => [
                    'label' => $address->label,
                    'recipient' => $address->recipient,
                    'phone' => $address->phone,
                    'province' => $address->province,
                    'city' => $address->city,
                    'district' => $address->district,
                    'postal_code' => $address->postal_code,
                    'detail' => $address->detail,
                    'is_default' => $address->is_default,
                ],
                'shipping_snapshot' => [
                    'courier' => $shippingRate->courier,
                    'service' => $shippingRate->service,
                    'cost' => $shippingCost,
                    'etd_days' => $shippingRate->etd_days,
                ],
                'voucher_code' => $voucher?->code,
                'notes' => $note,
                'expires_at' => $expiresAt,
            ]);
            $order->created_at = $createdAt;
            $order->save();

            // --- items + efek stok ---
            $paid = in_array($status, ['dibayar', 'diproses', 'dikirim', 'selesai'], true);
            foreach ($lines['items'] as $line) {
                /** @var ProductVariant $variant */
                $variant = $line['variant'];
                OrderItem::create([
                    'order_id' => $order->id,
                    'variant_id' => $variant->id,
                    'product_name_snapshot' => $variant->product->name,
                    'image' => $this->snapshotImageUrl($variant->product),
                    'sku' => $variant->sku,
                    'color' => $variant->color,
                    'size' => $variant->size,
                    'unit_price' => $line['unit_price'],
                    'quantity' => $line['qty'],
                    'subtotal' => $line['unit_price'] * $line['qty'],
                ]);

                if ($status === 'menunggu_pembayaran') {
                    $variant->reserved_stock += $line['qty'];
                    $variant->save();
                } elseif ($paid) {
                    $variant->stock -= $line['qty'];
                    $variant->save();
                    StockMovement::create([
                        'variant_id' => $variant->id,
                        'change' => -$line['qty'],
                        'reason' => "Pesanan {$orderNumber} dibayar, stok dipotong permanen",
                        'order_id' => $order->id,
                        'actor_id' => $this->gudang->id,
                        'created_at' => $createdAt->copy()->addMinutes(10),
                    ]);
                }
                // dibatalkan/kedaluwarsa: netral, tanpa mutasi stok
            }

            // --- payment ---
            $payment = new Payment([
                'order_id' => $order->id,
                'gateway' => 'manual',
                'gateway_transaction_id' => 'MAN-' . preg_replace('/\D/', '', sprintf('%s%04d', $createdAt->format('ymd'), $seq)),
                'status' => $paid ? 'success' : 'pending',
                'amount' => $order->total,
                'raw_payload' => ['mode' => 'manual', 'method' => $method],
                'paid_at' => $paid ? $createdAt->copy()->addMinutes(10) : null,
            ]);
            $payment->created_at = $createdAt;
            $payment->save();

            // --- shipment (dikirim & selesai saja) ---
            if (in_array($status, ['dikirim', 'selesai'], true)) {
                $shippedAt = $createdAt->copy()->addHours(20);
                if ($shippedAt->isFuture()) {
                    $shippedAt = now()->subHours(2);
                }
                $shipment = new Shipment([
                    'order_id' => $order->id,
                    'courier' => $shippingRate->courier,
                    'service' => $shippingRate->service,
                    'tracking_number' => sprintf('%s%07d', self::COURIERS[$courierIdx]['prefix'], 1000000 + $seq * 137),
                    'status' => $status === 'selesai' ? 'diterima' : 'dalam_perjalanan',
                    'shipped_at' => $shippedAt,
                    'delivered_at' => $status === 'selesai' ? $shippedAt->copy()->addDays(2) : null,
                ]);
                $shipment->created_at = $shippedAt;
                $shipment->save();
            }

            // --- timeline status logs ---
            $this->writeTimeline($order, $status, $customer, $createdAt);

            // --- voucher usage ---
            if ($voucher !== null) {
                VoucherUsage::create([
                    'voucher_id' => $voucher->id,
                    'user_id' => $customer->id,
                    'order_id' => $order->id,
                    'used_at' => $paid ? $createdAt->copy()->addMinutes(10) : $createdAt,
                    'discount' => $discount,
                ]);
            }
        }
    }

    /**
     * Timeline log lengkap: null -> status awal -> tiap transisi sah
     * sesuai Order::TRANSITIONS, dengan actor terkait.
     */
    private function writeTimeline(Order $order, string $status, User $customer, $createdAt): void
    {
        $log = function (array $args) use ($order) {
            OrderStatusLog::create($args + ['order_id' => $order->id]);
        };

        // checkout
        $log([
            'from_status' => null,
            'to_status' => 'menunggu_pembayaran',
            'actor_id' => $customer->id,
            'note' => 'Pesanan dibuat melalui checkout',
            'created_at' => $createdAt,
        ]);

        switch ($status) {
            case 'menunggu_pembayaran':
                return; // belum ada transisi lanjutan

            case 'kedaluwarsa':
                $log([
                    'from_status' => 'menunggu_pembayaran',
                    'to_status' => 'kedaluwarsa',
                    'actor_id' => null,
                    'note' => 'Batas pembayaran 60 menit terlampaui, stok dilepas otomatis',
                    'created_at' => $createdAt->copy()->addMinutes(61),
                ]);
                return;

            case 'dibatalkan':
                $log([
                    'from_status' => 'menunggu_pembayaran',
                    'to_status' => 'dibatalkan',
                    'actor_id' => $this->cs->id,
                    'note' => 'Pesanan dibatalkan sebelum pembayaran diterima',
                    'created_at' => $createdAt->copy()->addMinutes(120),
                ]);
                return;

            case 'dibayar':
                $log([
                    'from_status' => 'menunggu_pembayaran',
                    'to_status' => 'dibayar',
                    'actor_id' => $customer->id,
                    'note' => 'Pembayaran dikonfirmasi (gateway manual)',
                    'created_at' => $createdAt->copy()->addMinutes(10),
                ]);
                return;

            case 'diproses':
                $log([
                    'from_status' => 'menunggu_pembayaran',
                    'to_status' => 'dibayar',
                    'actor_id' => $customer->id,
                    'note' => 'Pembayaran dikonfirmasi (gateway manual)',
                    'created_at' => $createdAt->copy()->addMinutes(10),
                ]);
                $log([
                    'from_status' => 'dibayar',
                    'to_status' => 'diproses',
                    'actor_id' => $this->gudang->id,
                    'note' => 'Barang disiapkan dan dikemas di gudang',
                    'created_at' => $createdAt->copy()->addHours(8),
                ]);
                return;

            case 'dikirim':
            case 'selesai':
                $log([
                    'from_status' => 'menunggu_pembayaran',
                    'to_status' => 'dibayar',
                    'actor_id' => $customer->id,
                    'note' => 'Pembayaran dikonfirmasi (gateway manual)',
                    'created_at' => $createdAt->copy()->addMinutes(10),
                ]);
                $log([
                    'from_status' => 'dibayar',
                    'to_status' => 'diproses',
                    'actor_id' => $this->gudang->id,
                    'note' => 'Barang disiapkan dan dikemas di gudang',
                    'created_at' => $createdAt->copy()->addHours(8),
                ]);
                $log([
                    'from_status' => 'diproses',
                    'to_status' => 'dikirim',
                    'actor_id' => $this->gudang->id,
                    'note' => 'Paket diserahkan ke kurir, resi sudah terbit',
                    'created_at' => $createdAt->copy()->addHours(20),
                ]);
                if ($status === 'selesai') {
                    $log([
                        'from_status' => 'dikirim',
                        'to_status' => 'selesai',
                        'actor_id' => $this->cs->id,
                        'note' => 'Paket diterima pembeli, pesanan selesai',
                        'created_at' => $createdAt->copy()->addDays(2),
                    ]);
                }
                return;
        }
    }

    /** Pilih beberapa varian (produk aktif, stok cukup) untuk satu pesanan. */
    private function pickLines(int $itemCount): array
    {
        $items = [];
        $subtotal = 0;
        $weight = 0;

        for ($i = 0; $i < $itemCount; $i++) {
            $qty = 1 + mt_rand(0, 1);
            $variant = $this->nextVariant($qty);
            if ($variant === null) {
                $variant = $this->nextVariant(1);
                $qty = 1;
                if ($variant === null) {
                    break;
                }
            }
            $unitPrice = $variant->effectivePrice();
            $items[] = ['variant' => $variant, 'qty' => $qty, 'unit_price' => $unitPrice];
            $subtotal += $unitPrice * $qty;
            $weight += $variant->product->weight_gram * $qty;
        }

        return ['items' => $items, 'subtotal' => $subtotal, 'weight' => max($weight, 1)];
    }

    /** Tambah qty baris terakhir (maks 5) agar memenuhi min_spend voucher. */
    private function bumpLastLine(array &$lines): bool
    {
        $last = &$lines['items'][count($lines['items']) - 1];
        if ($last['qty'] >= 5 || $this->remaining[$last['variant']->id] < 1) {
            return false;
        }
        $last['qty']++;
        $this->remaining[$last['variant']->id]--;
        $lines['subtotal'] += $last['unit_price'];
        $lines['weight'] += $last['variant']->product->weight_gram;

        return true;
    }

    private function discountFor(Voucher $voucher, int $subtotal, int $shippingCost): int
    {
        return match ($voucher->type) {
            'persen' => min((int) floor($subtotal * $voucher->value / 100), $voucher->max_discount ?? PHP_INT_MAX),
            'nominal' => min($voucher->value, $subtotal),
            'gratis_ongkir' => $shippingCost,
            default => 0,
        };
    }

    /** Varian berikutnya dari pool dengan sisa stok cukup (agar stok akhir >= 0). */
    private function nextVariant(int $qty): ?ProductVariant
    {
        $n = count($this->pool);
        for ($i = 0; $i < $n; $i++) {
            $variant = $this->pool[($this->poolPointer + $i) % $n];
            if ($this->remaining[$variant->id] >= $qty) {
                $this->poolPointer = ($this->poolPointer + $i + 1) % $n;
                $this->remaining[$variant->id] -= $qty;

                return $variant;
            }
        }

        return null;
    }

    /** Isi pool: varian produk aktif dengan stok cukup besar untuk dialokasikan. */
    private function buildPool(): void
    {
        $variants = ProductVariant::query()
            ->whereIn('product_id', fn ($q) => $q->select('id')->from('products')->where('status', Product::STATUS_AKTIF))
            ->with('product:id,name,weight_gram')
            ->orderBy('id')
            ->get();

        foreach ($variants as $variant) {
            $this->remaining[$variant->id] = $variant->stock;
        }

        // acak urutan pool supaya pesanan menyebar ke banyak produk
        $this->pool = $variants
            ->filter(fn ($v) => $v->stock >= 8) // stok kecil dipertahankan untuk tampilan "menipis"
            ->shuffle()
            ->values()
            ->all();
    }

    private function snapshotImageUrl(Product $product): ?string
    {
        $path = $product->images()->orderBy('sort_order')->value('path');

        return $path !== null ? Storage::disk('public')->url($path) : null;
    }
}
