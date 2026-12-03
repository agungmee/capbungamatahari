<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartService
{
    /**
     * Ambil cart aktif: Bearer user → cart user; X-Cart-Token → cart tamu
     * (buat baru bila token belum dikenal).
     */
    public function resolve(Request $request, bool $createIfMissing = true): ?Cart
    {
        $user = $request->user();

        if ($user) {
            $cart = Cart::firstWhere('user_id', $user->id);
            if (! $cart && $createIfMissing) {
                $cart = Cart::create(['user_id' => $user->id]);
            }

            return $cart;
        }

        $token = $request->header('X-Cart-Token');
        if (! $token) {
            return $createIfMissing ? Cart::create(['guest_token' => (string) \Str::uuid()]) : null;
        }

        $cart = Cart::firstWhere('guest_token', $token);

        if (! $cart && $createIfMissing) {
            $cart = Cart::create(['guest_token' => $token]);
        }

        return $cart;
    }

    /**
     * Tambah item. Melempar \DomainException bila stok kurang (→ 409).
     */
    public function addItem(Cart $cart, int $variantId, int $quantity): CartItem
    {
        return DB::transaction(function () use ($cart, $variantId, $quantity) {
            $variant = ProductVariant::lockForUpdate()->findOrFail($variantId);

            $existing = CartItem::where('cart_id', $cart->id)->where('variant_id', $variantId)->first();
            $wanted = $quantity + ($existing?->quantity ?? 0);

            if ($variant->availableStock() < $wanted) {
                throw new \DomainException(
                    'Stok tidak mencukupi untuk varian '.$variant->sku.' (tersedia '.$variant->availableStock().').'
                );
            }

            if ($existing) {
                $existing->update(['quantity' => $wanted]);

                return $existing;
            }

            return CartItem::create([
                'cart_id' => $cart->id,
                'variant_id' => $variantId,
                'quantity' => $quantity,
            ]);
        });
    }

    /**
     * Ubah jumlah item. Melempar \DomainException bila stok kurang (→ 409).
     */
    public function updateQuantity(Cart $cart, CartItem $item, int $quantity): CartItem
    {
        if ($item->cart_id !== $cart->id) {
            abort(404, 'Item keranjang tidak ditemukan.');
        }

        if ($quantity <= 0) {
            $item->delete();

            return $item;
        }

        return DB::transaction(function () use ($item, $quantity) {
            $variant = ProductVariant::lockForUpdate()->findOrFail($item->variant_id);

            if ($variant->availableStock() < $quantity) {
                throw new \DomainException(
                    'Stok tidak mencukupi untuk varian '.$variant->sku.' (tersedia '.$variant->availableStock().').'
                );
            }

            $item->update(['quantity' => $quantity]);

            return $item;
        });
    }

    public function removeItem(Cart $cart, CartItem $item): void
    {
        if ($item->cart_id !== $cart->id) {
            abort(404, 'Item keranjang tidak ditemukan.');
        }

        $item->delete();
    }

    /**
     * Merge cart tamu ke cart user (quantity dijumlah, dibatasi stok).
     */
    public function merge(Cart $guestCart, Cart $userCart): Cart
    {
        if ($guestCart->id === $userCart->id) {
            return $userCart;
        }

        DB::transaction(function () use ($guestCart, $userCart) {
            foreach ($guestCart->items as $item) {
                $existing = CartItem::where('cart_id', $userCart->id)
                    ->where('variant_id', $item->variant_id)
                    ->first();

                $wanted = ($existing?->quantity ?? 0) + $item->quantity;
                $variant = ProductVariant::lockForUpdate()->find($item->variant_id);
                $wanted = min($wanted, $variant->availableStock());

                if ($wanted <= 0) {
                    $existing?->delete();
                    $item->delete();

                    continue;
                }

                if ($existing) {
                    $existing->update(['quantity' => $wanted]);
                } else {
                    CartItem::create([
                        'cart_id' => $userCart->id,
                        'variant_id' => $item->variant_id,
                        'quantity' => $wanted,
                    ]);
                }

                $item->delete();
            }

            // Voucher tamu ikut dibawa bila user belum memilih voucher
            if ($guestCart->voucher_code && ! $userCart->voucher_code) {
                $userCart->update(['voucher_code' => $guestCart->voucher_code]);
            }

            $guestCart->delete();
        });

        return $userCart->fresh(['items']);
    }

    /**
     * Payload Cart persis kontrak: item + subtotal + voucher + total.
     */
    public function toResource(Cart $cart): array
    {
        $cart->load(['items.variant.product.images', 'items.variant.product.category']);

        $items = $cart->items->map(function (CartItem $item) {
            $variant = $item->variant;
            // Harga flash sale diprioritaskan (konsisten dgn checkout & PDP).
            $unit = \App\Services\FlashSale::priceFor($variant) ?? $variant->effectivePrice();

            // Keranjang menampilkan foto varian yang dipilih bila tersedia.
            $imgPath = optional($variant->images->first())->path
                ?? optional($variant->product->images->whereNull('variant_id')->first())->path
                ?? optional($variant->product->images->first())->path;

            return [
                'id' => $item->id,
                'product' => [
                    'slug' => $variant->product->slug,
                    'name' => $variant->product->name,
                    'image' => $imgPath
                        ? \Illuminate\Support\Facades\Storage::disk('public')->url($imgPath)
                        : null,
                ],
                'variant' => [
                    'id' => $variant->id,
                    'color' => $variant->color,
                    'size' => $variant->size,
                    // Berat per satuan — dipakai checkout utk memperkirakan
                    // ongkir dgn berat yang sama persis dgn hitungan server
                    // (Σ weight × qty), supaya tarif yang dipilih dan
                    // divalidasi identik.
                    'weight_gram' => (int) ($variant->weight_gram ?? $variant->product->weight_gram ?? 0),
                ],
                'unit_price' => $unit,
                'quantity' => $item->quantity,
                'stock' => $variant->availableStock(),
                'subtotal' => $unit * $item->quantity,
            ];
        })->values();

        $subtotal = (int) $items->sum('subtotal');

        $voucherInfo = null;
        $discount = 0;

        if ($cart->voucher_code) {
            $result = app(VoucherService::class)->evaluate($cart->voucher_code, $subtotal, $cart->user_id);
            if ($result) {
                $discount = $result['discount'];
                $voucherInfo = [
                    'code' => $result['code'],
                    'type' => $result['type'],
                    'discount' => $discount,
                ];
            } else {
                // Voucher tidak lagi valid → bersihkan
                $cart->update(['voucher_code' => null]);
            }
        }

        return [
            'id' => $cart->id,
            'items' => $items->all(),
            'item_count' => (int) $items->sum('quantity'),
            'subtotal' => $subtotal,
            'voucher' => $voucherInfo,
            'discount' => $discount,
            'shipping_cost' => null,
            'total' => max(0, $subtotal - $discount),
        ];
    }
}
