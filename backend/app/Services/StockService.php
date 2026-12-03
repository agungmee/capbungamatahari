<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Stok: reserve (checkout) → kurangi permanen (dibayar) → lepas (batal/kedaluwarsa).
 * Konsistensi pakai UPDATE ... WHERE stock - reserved_stock >= qty di dalam transaksi.
 */
class StockService
{
    /**
     * Reserve stok utk semua item order. Throw \DomainException (409) bila stok kurang.
     *
     * @param  iterable<array{variant_id: int, quantity: int}>  $items
     */
    public function reserve(Order $order, iterable $items): void
    {
        DB::transaction(function () use ($order, $items) {
            foreach ($items as $item) {
                $affected = DB::table('product_variants')
                    ->where('id', $item['variant_id'])
                    ->whereRaw('stock - reserved_stock >= ?', [$item['quantity']])
                    ->update([
                        'reserved_stock' => DB::raw('reserved_stock + '.(int) $item['quantity']),
                        'updated_at' => now(),
                    ]);

                if ($affected === 0) {
                    throw new \DomainException('Stok berubah saat checkout, silakan periksa keranjang lagi.');
                }
            }
        });
    }

    /**
     * Kurangi stok permanen (pembayaran sukses): stock -= qty, reserved_stock -= qty.
     * Idempoten: hanya dipanggil sekali per order (dicek status sebelumnya).
     */
    public function deductPermanently(Order $order): void
    {
        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                if (! $item->variant_id) {
                    continue;
                }

                DB::table('product_variants')
                    ->where('id', $item->variant_id)
                    ->update([
                        'stock' => DB::raw('GREATEST(stock - '.(int) $item['quantity'].', 0)'),
                        'reserved_stock' => DB::raw('GREATEST(reserved_stock - '.(int) $item['quantity'].', 0)'),
                        'updated_at' => now(),
                    ]);

                StockMovement::create([
                    'variant_id' => $item->variant_id,
                    'change' => -$item->quantity,
                    'reason' => 'Pembayaran pesanan '.$order->order_number,
                    'order_id' => $order->id,
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Lepas reserve (order kedaluwarsa / dibatalkan sebelum bayar).
     */
    public function releaseReserved(Order $order): void
    {
        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                if (! $item->variant_id) {
                    continue;
                }

                DB::table('product_variants')
                    ->where('id', $item->variant_id)
                    ->update([
                        'reserved_stock' => DB::raw('GREATEST(reserved_stock - '.(int) $item['quantity'].', 0)'),
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    /**
     * Kembalikan stok (order dibatalkan/dikembalikan SETELAH pembayaran).
     */
    public function restock(Order $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            foreach ($order->items as $item) {
                if (! $item->variant_id) {
                    continue;
                }

                DB::table('product_variants')
                    ->where('id', $item->variant_id)
                    ->update([
                        'stock' => DB::raw('stock + '.(int) $item['quantity']),
                        'updated_at' => now(),
                    ]);

                StockMovement::create([
                    'variant_id' => $item->variant_id,
                    'change' => $item->quantity,
                    'reason' => $reason,
                    'order_id' => $order->id,
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Penyesuaian manual stok oleh admin — wajib alasan (PRD §10.2).
     */
    public function adjust(ProductVariant $variant, int $change, string $reason, ?int $actorId): ProductVariant
    {
        return DB::transaction(function () use ($variant, $change, $reason, $actorId) {
            $newStock = max(0, $variant->stock + $change);
            $actual = $newStock - $variant->stock;

            $variant->update(['stock' => $newStock]);

            if ($actual !== 0) {
                StockMovement::create([
                    'variant_id' => $variant->id,
                    'change' => $actual,
                    'reason' => $reason,
                    'actor_id' => $actorId,
                    'created_at' => now(),
                ]);
            }

            return $variant->refresh();
        });
    }
}
